import { Button, Input, Select, TextArea } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { get, key, left, MINE, PARTS, type Egg, type Front, type Plan, type Server, type Size, type Use } from '../api';
import { useSend } from '../hooks';
import { Ask, Choices, Dot, Empty, Field, Has, Parts, Quiet, Wrong } from '../parts';
import type { SellerTab } from '../Seller';
import { Bars, SizeFields, whole, type Typed } from '../Share';
import { useWords } from '../words';

const START: Size = { memory: 2048, cpu: 100, disk: 5120, ports: 0, databases: 0, backups: 1 };

/** One field of an egg, as the egg wants it. */
function Variable({ field, value, onChange }: { field: Egg['fields'][number]; value: string; onChange: (value: string) => void }) {
    const { t } = useWords();
    const options = field.kind === 'switch' ? [{ value: '1', label: t('yes') }, { value: '0', label: t('no') }] : field.options?.map((one) => ({ value: one, label: one || '-' }));
    return (
        <Field label={field.name} help={field.help}>
            {(id) => (options ? <Select id={id} value={value} onChange={(next) => onChange(String(next))} options={options} /> : <Input id={id} dir='ltr' inputMode={field.kind === 'number' ? 'numeric' : undefined} maxLength={2000} value={value} onChange={(event) => onChange(event.target.value)} />)}
        </Field>
    );
}

function Make({ front, person, onClose }: { front: Front; person: number | null; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [press] = useState(key);
    const [who, setWho] = useState<number>(person ?? front.people[0]?.id ?? 0);
    const [egg, setEgg] = useState<number>(front.eggs[0]?.id ?? 0);
    const plans = front.plans.filter((one) => !one.eggs.length || one.eggs.includes(egg));
    const [plan, setPlan] = useState<number>(plans[0]?.id ?? 0);
    const [own, setOwn] = useState<Typed>(START);
    const [name, setName] = useState('');
    const [image, setImage] = useState<string | null>(null);
    const [typed, setTyped] = useState<Record<string, string>>({});
    const game = front.eggs.find((one) => one.id === egg);
    const chosen: Plan | undefined = plans.find((one) => one.id === plan);
    const size: Typed = chosen?.size ?? own;
    const change = (next: number) => {
        setEgg(next);
        setTyped({});
        setImage(null);
        const fit = front.plans.filter((one) => !one.eggs.length || one.eggs.includes(next));
        if (plan !== 0 && !fit.some((one) => one.id === plan)) setPlan(fit[0]?.id ?? 0);
    };
    const go = async () => {
        const fields = Object.fromEntries((game?.fields ?? []).map((one) => [one.env, typed[one.env] ?? one.value]));
        if (await send('post', `${MINE}/servers`, { press, person: who || null, egg, plan: chosen?.id ?? null, name: name.trim(), size, image: image ?? game?.images[0]?.image ?? null, fields }, t('servers.started'))) onClose();
    };
    const missing = (game?.fields ?? []).some((one) => one.needed && !(typed[one.env] ?? one.value).trim());
    return (
        <Ask
            wide
            title={t('servers.new')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!name.trim() || !game || !whole(size) || missing} isLoading={busy} onClick={() => void go()}>
                    {t('servers.make')}
                </Button>
            }
        >
            <Field label={t('servers.for')}>{(id) => <Select id={id} value={String(who)} onChange={(next) => setWho(Number(next))} options={[...front.people.map((one) => ({ value: String(one.id), label: one.full ? `${one.full} (${one.name})` : one.name })), { value: '0', label: t('servers.myself') }]} />}</Field>
            <Field label={t('servers.name')}>{(id) => <Input id={id} maxLength={60} autoComplete='off' value={name} onChange={(event) => setName(event.target.value)} />}</Field>
            <Field label={t('servers.kind')}>{(id) => <Select id={id} value={String(egg)} onChange={(next) => change(Number(next))} options={front.eggs.map((one) => ({ value: String(one.id), label: one.name }))} />}</Field>
            <Choices label={t('servers.size')} now={chosen?.id ?? 0} onChange={setPlan} columns all={[...plans.map((one) => ({ id: one.id, name: one.name, text: <Has size={one.size} /> })), { id: 0, name: t('servers.own_size') }]} />
            {!chosen && <SizeFields size={own} onChange={setOwn} />}
            {game && (game.fields.length > 0 || game.images.length > 1) && (
                <details className='rese-fold' open={missing || undefined}>
                    <summary>{t('servers.more')}</summary>
                    <div>
                        {game.images.length > 1 && <Field label={t('servers.image')}>{(id) => <Select id={id} value={image ?? game.images[0]!.image} onChange={(next) => setImage(String(next))} options={game.images.map((one) => ({ value: one.image, label: one.name }))} />}</Field>}
                        {game.fields.map((one) => (
                            <Variable key={one.env} field={one} value={typed[one.env] ?? one.value} onChange={(value) => setTyped({ ...typed, [one.env]: value })} />
                        ))}
                    </div>
                </details>
            )}
            <Bars few share={front.share} wish={{ servers: 1, ...Object.fromEntries(PARTS.map((what) => [what, size[what] ?? 0])) }} />
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

const tone = (one: Server) => (one.step === 'failed' ? 'bad' : one.step !== 'ready' || one.state === 'busy' ? 'wait' : one.state === 'open' ? 'good' : 'bad') as 'good' | 'wait' | 'bad';
const said = (one: Server) => (one.step === 'ready' ? `servers.is_${one.state}` : `servers.is_${one.step}`);

function Card({ server, front, use, onClose }: { server: Server; front: Front; use: Use | undefined; onClose: () => void }) {
    const { t, much, day } = useWords();
    const { send, busy, error, clear } = useSend();
    const [view, setView] = useState<'all' | 'size' | 'pause' | 'delete'>('all');
    const [name, setName] = useState(server.name);
    const [size, setSize] = useState<Typed>(server.size);
    const [reason, setReason] = useState('');
    const [sure, setSure] = useState('');
    const url = `${MINE}/servers/${server.id}`;
    const may = front.state === 'open' && server.step === 'ready';
    const show = (next: typeof view) => {
        clear();
        setView(next);
    };
    if (view === 'size') {
        const more = Object.fromEntries(PARTS.map((what) => [what, Math.max(0, (size[what] ?? 0) - server.size[what])]));
        return (
            <Ask
                wide
                title={t('servers.change')}
                onClose={onClose}
                busy={busy}
                footer={
                    <Button disabled={!name.trim() || !PARTS.every((what) => size[what] !== null)} isLoading={busy} onClick={async () => (await send('put', url, { name: name.trim(), size, before: server.size }, t('saved'))) && onClose()}>
                        {t('save')}
                    </Button>
                }
            >
                <Field label={t('servers.name')}>{(id) => <Input id={id} maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />}</Field>
                <SizeFields size={size} onChange={setSize} />
                <Bars few share={front.share} wish={more} />
                <Quiet>{t('servers.change_text')}</Quiet>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    if (view === 'pause') {
        return (
            <Ask
                title={t('servers.pause')}
                onClose={onClose}
                busy={busy}
                kept
                footer={
                    <Button isLoading={busy} onClick={async () => (await send('post', `${url}/pause`, { reason: reason.trim() }, t('servers.paused'))) && onClose()}>
                        {t('servers.pause')}
                    </Button>
                }
            >
                <p>{t('servers.pause_text', { server: server.name })}</p>
                <Field label={t('servers.reason')} help={t('servers.reason_help')}>
                    {(id) => <TextArea id={id} rows={2} maxLength={300} value={reason} onChange={(event) => setReason(event.target.value)} />}
                </Field>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    if (view === 'delete') {
        return (
            <Ask
                title={t('servers.delete')}
                onClose={onClose}
                busy={busy}
                kept
                footer={
                    <Button.Danger disabled={sure.trim() !== server.name.trim()} isLoading={busy} onClick={async () => (await send('delete', url, { name: sure }, t('servers.deleted'))) && onClose()}>
                        {t('servers.delete')}
                    </Button.Danger>
                }
            >
                <p>{t('servers.delete_text', { server: server.name })}</p>
                <Field label={t('type_name', { name: server.name })}>{(id) => <Input id={id} autoComplete='off' value={sure} onChange={(event) => setSure(event.target.value)} />}</Field>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    const rows = [
        { name: t('servers.for'), value: server.mine ? t('servers.myself') : server.owner },
        { name: t('servers.kind'), value: server.egg },
        { name: t('servers.plan'), value: front.plans.find((one) => one.id === server.plan)?.name },
        { name: t('servers.address'), value: server.address },
        { name: t('servers.made'), value: day(server.made) },
    ].filter((one) => one.value);
    return (
        <Ask
            title={server.name}
            onClose={onClose}
            busy={busy}
            footer={
                server.step === 'failed' ? (
                    <Button isLoading={busy} onClick={async () => (await send('delete', url, { forget: true })) && onClose()}>
                        {t('servers.forget')}
                    </Button>
                ) : server.state === 'seller' ? (
                    <Button disabled={!may} isLoading={busy} onClick={async () => (await send('post', `${url}/open`, {}, t('servers.opened'))) && onClose()}>
                        {t('servers.open')}
                    </Button>
                ) : (
                    <Button disabled={!may || server.state !== 'open'} onClick={() => show('pause')}>
                        {t('servers.pause')}
                    </Button>
                )
            }
        >
            <p className='rese-state'>
                <Dot tone={tone(server)} />
                <span>{t(said(server))}</span>
            </p>
            {server.step === 'ready' && server.state === 'host' && <p>{t('servers.host_text')}</p>}
            {server.reason && <p>{server.reason}</p>}
            {server.problem && <p className='rese-wrong'>{server.problem}</p>}
            <dl className='rese-bill'>
                {rows.map((one) => (
                    <div key={one.name}>
                        <dt>{one.name}</dt>
                        <dd>
                            <bdi>{one.value}</bdi>
                        </dd>
                    </div>
                ))}
            </dl>
            <Has size={server.size} />
            {server.step === 'ready' &&
                (use ? (
                    <Bars few share={{ limits: { ...front.share.limits, memory: server.size.memory || null, cpu: server.size.cpu || null, disk: server.size.disk || null, servers: null, ports: null, databases: null, backups: null }, taken: { memory: use.memory, cpu: use.cpu, disk: use.disk, servers: 0, ports: 0, databases: 0, backups: 0 } }} />
                ) : (
                    use === null && <Quiet>{t('servers.no_use')}</Quiet>
                ))}
            {use && <Quiet>{t(use.state === 'running' ? 'servers.runs' : 'servers.rests', { much: much('memory', use.memory) })}</Quiet>}
            {server.step === 'ready' && (
                <div className='rese-buttons'>
                    <Button isSecondary disabled={!may || server.state === 'busy'} onClick={() => show('size')}>
                        {t('servers.change')}
                    </Button>
                    <Button isSecondary disabled={!may || server.state === 'host'} onClick={() => show('delete')}>
                        {t('servers.delete')}
                    </Button>
                </div>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

export default function Servers({ front, person, make, open }: { front: Front; person: number | null; make: boolean; open: (tab: SellerTab) => void }) {
    const { t, much } = useWords();
    const [what, setWhat] = useState('');
    const [card, setCard] = useState<number | null>(null);
    const [page, setPage] = useState(0);
    const [making, setMaking] = useState(false);
    const found = front.servers.filter((one) => `${one.name} ${one.owner ?? ''} ${one.egg ?? ''} ${one.address ?? ''}`.toLowerCase().includes(what.trim().toLowerCase()));
    const pages = Math.max(1, Math.ceil(found.length / 12));
    const at = Math.min(page, pages - 1);
    const seen = found.slice(at * 12, at * 12 + 12);
    const ready = seen.filter((one) => one.step === 'ready').map((one) => one.id);
    const { data: use } = useQuery({ queryKey: ['rese-use', ready.join()], enabled: ready.length > 0, queryFn: async () => (await get<{ use: Record<string, Use> }>(`${MINE}/use`, { ids: ready.join() })).use, refetchInterval: 15_000 });
    const now = card === null ? undefined : front.servers.find((one) => one.id === card);
    const full = left(front.share, 'servers') === 0;
    const may = front.state === 'open' && front.eggs.length > 0 && !full;
    const shut = () => {
        setMaking(false);
        // The address without the card, so that going back does not open it again.
        if (make) open('servers');
    };
    return (
        <>
            <div className='rese-line'>
                {front.servers.length > 5 ? (
                    <Input
                        className='rese-search'
                        type='search'
                        aria-label={t('search')}
                        placeholder={t('search')}
                        value={what}
                        onChange={(event) => {
                            setWhat(event.target.value);
                            setPage(0);
                        }}
                    />
                ) : (
                    <Quiet>{t(full ? 'servers.full' : front.eggs.length ? 'servers.about' : 'servers.no_eggs')}</Quiet>
                )}
                <Button disabled={!may} onClick={() => setMaking(true)}>
                    {t('servers.new')}
                </Button>
            </div>
            {front.servers.length === 0 ? (
                <Empty title={t('servers.none')} />
            ) : found.length === 0 ? (
                <Empty title={t('nothing_found')} />
            ) : (
                <ul className='rese-list'>
                    {seen.map((one) => {
                        const uses = use?.[one.id];
                        return (
                            <li key={one.id}>
                                <button type='button' className='rese-row rese-press' onClick={() => setCard(one.id)}>
                                    <span className='rese-tight'>
                                        <span className='rese-state rese-strong'>
                                            <Dot tone={tone(one)} />
                                            <bdi>{one.name}</bdi>
                                        </span>
                                        <Quiet>
                                            <Parts all={[one.step === 'ready' && one.state === 'open' ? null : t(said(one)), one.mine ? t('servers.myself') : one.owner, one.egg]} />
                                        </Quiet>
                                    </span>
                                    <span className='rese-end rese-quiet'>
                                        <bdi>{uses ? t('servers.use', { memory: much('memory', uses.memory), of: much('memory', one.size.memory), cpu: much('cpu', uses.cpu) }) : much('memory', one.size.memory)}</bdi>
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
            {pages > 1 && (
                <div className='rese-line'>
                    <Button isSecondary disabled={at === 0} onClick={() => setPage(at - 1)}>
                        {t('earlier')}
                    </Button>
                    <Quiet>{t('page', { page: at + 1, pages })}</Quiet>
                    <Button isSecondary disabled={at >= pages - 1} onClick={() => setPage(at + 1)}>
                        {t('further')}
                    </Button>
                </div>
            )}
            {(making || make) && may && <Make front={front} person={person} onClose={shut} />}
            {now && <Card key={now.id} server={now} front={front} use={use?.[now.id]} onClose={() => setCard(null)} />}
        </>
    );
}
