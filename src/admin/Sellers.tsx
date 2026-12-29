import { Button, Checkbox, Input, Switch, TextArea } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ADMIN, AMOUNTS, get, type Invited, type LogRow, type Overview, type Person, type Seller, type Server, type State, type What } from '../api';
import { useSend } from '../hooks';
import { Log } from '../Log';
import { Ask, Choices, Dot, Empty, Field, Heard, Much, Parts, Pending, Quiet, Wrong } from '../parts';
import { Bars } from '../Share';
import { useWords } from '../words';

type Limits = Record<What, number | null>;
/** Something to start from. Nothing here is unlimited, because that has to be a choice. */
const START: Limits = { memory: 16384, cpu: 800, disk: 102400, servers: 10, ports: 10, databases: 10, backups: 20 };

function Ticks({ label, help, all, now, onChange }: { label: string; help?: string; all: { id: number; name: string; more?: string }[]; now: number[]; onChange: (now: number[]) => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const seen = all.filter((one) => `${one.name} ${one.more ?? ''}`.toLowerCase().includes(what.trim().toLowerCase()));
    return (
        <fieldset className='rese-field'>
            <legend className='rese-label'>{label}</legend>
            {help && <Quiet>{help}</Quiet>}
            {all.length > 8 && <Input type='search' aria-label={t('search')} placeholder={t('search')} value={what} onChange={(event) => setWhat(event.target.value)} />}
            <div className='rese-ticks rese-scroll'>
                {seen.map((one) => (
                    <label key={one.id} className='rese-tick'>
                        <Checkbox checked={now.includes(one.id)} onChange={(on: boolean) => onChange(on ? [...now, one.id] : now.filter((id) => id !== one.id))} />
                        <span>
                            <Parts all={[one.name, one.more]} />
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function Who({ now, onChange }: { now: { id: number; name: string } | null; onChange: (one: { id: number; name: string } | null) => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const { data } = useQuery({ queryKey: ['rese-admin', 'people', what.trim()], enabled: now === null, queryFn: () => get<{ people: { id: number; name: string; email: string }[] }>(`${ADMIN}/people`, { what: what.trim() }), staleTime: 10_000 });
    if (now) {
        return (
            <div className='rese-line'>
                <bdi className='rese-strong'>{now.name}</bdi>
                <Button isSecondary onClick={() => onChange(null)}>
                    {t('change')}
                </Button>
            </div>
        );
    }
    return (
        <Field label={t('sellers.who')} help={t('sellers.who_help')}>
            {(id) => (
                <>
                    <Input id={id} type='search' autoComplete='off' value={what} onChange={(event) => setWhat(event.target.value)} />
                    <ul className='rese-list rese-scroll'>
                        {data?.people.map((one) => (
                            <li key={one.id}>
                                <button type='button' className='rese-row rese-press' onClick={() => onChange(one)}>
                                    <span>
                                        <Parts all={[one.name, one.email]} />
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    {data?.people.length === 0 && <Quiet>{t('nothing_found')}</Quiet>}
                </>
            )}
        </Field>
    );
}

/** A share, given for the first time or changed. */
function ShareCard({ seller, all, onClose }: { seller: Seller | null; all: Overview; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [who, setWho] = useState<{ id: number; name: string } | null>(seller?.user ?? null);
    const [limits, setLimits] = useState<Limits>(seller?.share.limits ?? START);
    const [eggs, setEggs] = useState<number[]>(seller?.eggs ?? []);
    const [nodes, setNodes] = useState<number[]>(seller?.nodes ?? []);
    const [sender, setSender] = useState(seller?.sender ?? '');
    const wrong = AMOUNTS.some((what) => Number.isNaN(limits[what]));
    const save = async () => {
        const share = { limits, eggs: eggs.filter((id) => all.eggs.some((one) => one.id === id)), nodes: nodes.filter((id) => all.nodes.some((one) => one.id === id)), sender: sender.trim() || null };
        if (await (seller ? send('put', `${ADMIN}/sellers/${seller.id}`, { ...share, version: seller.version }, t('saved')) : send('post', `${ADMIN}/sellers`, { ...share, user: who?.id }, t('sellers.given')))) onClose();
    };
    return (
        <Ask
            wide
            title={seller ? t('sellers.share') : t('sellers.give')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!who || wrong || !eggs.length} isLoading={busy} onClick={() => void save()}>
                    {seller ? t('save') : t('sellers.give')}
                </Button>
            }
        >
            {!seller && <Who now={who} onChange={setWho} />}
            <div className='rese-fields rese-sizes'>
                {AMOUNTS.map((what) => (
                    <div key={what} className='rese-field'>
                        <span aria-hidden className='rese-label'>
                            {t(`what.${what}`)}
                        </span>
                        <Heard label={t(`what.${what}`)}>{(id) => <Much id={id} free what={what === 'memory' || what === 'cpu' || what === 'disk' ? what : 'count'} value={limits[what]} onChange={(value) => setLimits({ ...limits, [what]: value })} />}</Heard>
                    </div>
                ))}
            </div>
            <Quiet>{t('sellers.empty_is_all')}</Quiet>
            <Ticks label={t('sellers.eggs')} all={all.eggs.map((one) => ({ id: one.id, name: one.name, more: one.group }))} now={eggs} onChange={setEggs} />
            <Ticks label={t('sellers.nodes')} help={t('sellers.nodes_help')} all={all.nodes.map((one) => ({ id: one.id, name: one.name }))} now={nodes} onChange={setNodes} />
            <Field label={t('sellers.sender')} help={t('sellers.sender_help')}>
                {(id) => <Input id={id} type='email' dir='ltr' autoComplete='off' value={sender} onChange={(event) => setSender(event.target.value)} />}
            </Field>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

const tone = (state: State) => (state === 'open' ? 'good' : state === 'paused' ? 'wait' : 'bad') as 'good' | 'wait' | 'bad';

function StateCard({ seller, onClose }: { seller: Seller; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [state, setState] = useState<State>(seller.state);
    const [reason, setReason] = useState(seller.reason);
    return (
        <Ask
            title={t('sellers.state')}
            onClose={onClose}
            busy={busy}
            kept
            footer={
                <Button disabled={state === seller.state} isLoading={busy} onClick={async () => (await send('post', `${ADMIN}/sellers/${seller.id}/state`, { state, reason: reason.trim() }, t('saved'))) && onClose()}>
                    {t('save')}
                </Button>
            }
        >
            <Choices label={seller.name} now={state} onChange={setState} all={(['open', 'paused', 'stopped'] as const).map((id) => ({ id, name: t(`sellers.${id}`), text: t(`sellers.${id}_text`) }))} />
            {state !== 'open' && (
                <Field label={t('sellers.reason')} help={t('sellers.reason_help')}>
                    {(id) => <TextArea id={id} rows={2} maxLength={300} value={reason} onChange={(event) => setReason(event.target.value)} />}
                </Field>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

function EndCard({ seller, onClose }: { seller: Seller; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [name, setName] = useState('');
    return (
        <Ask
            title={t('sellers.end')}
            onClose={onClose}
            busy={busy}
            kept
            footer={
                <Button.Danger disabled={name.trim() !== seller.user.name} isLoading={busy} onClick={async () => (await send('delete', `${ADMIN}/sellers/${seller.id}`, { name }, t('sellers.ended'))) && onClose()}>
                    {t('sellers.end')}
                </Button.Danger>
            }
        >
            <p>{t('sellers.end_text', { name: seller.name })}</p>
            <Field label={t('type_name', { name: seller.user.name })}>{(id) => <Input id={id} dir='ltr' autoComplete='off' value={name} onChange={(event) => setName(event.target.value)} />}</Field>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

/** A server of a share, for the host: who paused it, and the switch only the host has. */
function Row({ seller, server, again }: { seller: number; server: Server; again: () => Promise<unknown> }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const paused = server.step !== 'ready' || server.held ? null : server.state === 'seller' ? t('sellers.by_seller') : server.state === 'host' ? t('sellers.by_host') : null;
    return (
        <li className='rese-row'>
            <span className='rese-tight'>
                <bdi>{server.name}</bdi>
                <Quiet>
                    <Parts all={[server.owner, server.egg, paused, server.problem]} />
                </Quiet>
                {server.step !== 'failed' && <Switch checked={server.held} disabled={busy} onChange={async (held: boolean) => void ((await send('put', `${ADMIN}/sellers/${seller}/servers/${server.id}`, { held }, t('saved'))) && (await again()))} label={t('sellers.hold', { server: server.name })} />}
                <Wrong>{error}</Wrong>
            </span>
        </li>
    );
}

function Card({ seller, onClose, go }: { seller: Seller; onClose: () => void; go: (view: 'share' | 'state' | 'end') => void }) {
    const { t, day } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['rese-admin', 'seller', seller.id], queryFn: () => get<{ servers: Server[]; people: Person[]; invited: Invited[]; log: { rows: LogRow[]; page: number; pages: number } }>(`${ADMIN}/sellers/${seller.id}`) });
    return (
        <Ask wide title={seller.name} onClose={onClose} footer={<Button onClick={() => go('share')}>{t('sellers.share')}</Button>}>
            <Quiet>
                <Parts all={[seller.user.name, seller.user.email, t('sellers.since', { day: day(seller.since) }), seller.domain, seller.source && t('sellers.source', { name: seller.source })]} />
            </Quiet>
            <p className='rese-state'>
                <Dot tone={tone(seller.state)} />
                <span>{t(`sellers.${seller.state}`)}</span>
            </p>
            {seller.reason && <p>{seller.reason}</p>}
            <Bars share={seller.share} />
            <div className='rese-buttons'>
                <Button isSecondary onClick={() => go('state')}>
                    {t('sellers.state')}
                </Button>
                <Button isSecondary onClick={() => go('end')}>
                    {t('sellers.end')}
                </Button>
            </div>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : (
                <>
                    <details className='rese-fold'>
                        <summary>{t('sellers.servers', { count: data.servers.length })}</summary>
                        {data.servers.length > 0 && <Quiet>{t('sellers.hold_text')}</Quiet>}
                        <ul className='rese-list rese-scroll'>
                            {data.servers.map((one) => (
                                <Row key={one.id} seller={seller.id} server={one} again={refetch} />
                            ))}
                        </ul>
                    </details>
                    <details className='rese-fold'>
                        <summary>{t('sellers.people', { count: data.people.length + data.invited.length })}</summary>
                        <ul className='rese-list rese-scroll'>
                            {data.invited.map((one) => (
                                <li key={`invited-${one.id}`} className='rese-row'>
                                    <span className='rese-tight'>
                                        <bdi>{one.full}</bdi>
                                        <Quiet>
                                            <Parts all={[one.email, t('people.waiting')]} />
                                        </Quiet>
                                    </span>
                                </li>
                            ))}
                            {data.people.map((one) => (
                                <li key={one.id} className='rese-row'>
                                    <span className='rese-tight'>
                                        <bdi>{one.full || one.name}</bdi>
                                        <Quiet>
                                            <Parts all={[one.email]} />
                                        </Quiet>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </details>
                    <details className='rese-fold'>
                        <summary>{t('seller.log')}</summary>
                        <div className='rese-scroll'>
                            <Log data={data.log} />
                        </div>
                    </details>
                </>
            )}
        </Ask>
    );
}

export default function Sellers({ all }: { all: Overview }) {
    const { t, much } = useWords();
    const [card, setCard] = useState<{ id: number | null; view: 'card' | 'share' | 'state' | 'end' } | null>(null);
    const now = card?.id ? all.sellers.find((one) => one.id === card.id) : undefined;
    const close = () => setCard(null);
    return (
        <>
            <div className='rese-line'>
                <Quiet>{t('sellers.about')}</Quiet>
                <Button onClick={() => setCard({ id: null, view: 'share' })}>{t('sellers.give')}</Button>
            </div>
            {all.counts.waiting > 0 && <p className='rese-box'>{t('sellers.waiting', { count: all.counts.waiting })}</p>}
            {all.sellers.length === 0 ? (
                <Empty title={t('sellers.none')}>
                    <Quiet>{t('sellers.none_text')}</Quiet>
                </Empty>
            ) : (
                <ul className='rese-list'>
                    {all.sellers.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='rese-row rese-press' onClick={() => setCard({ id: one.id, view: 'card' })}>
                                <span className='rese-tight'>
                                    <span className='rese-state rese-strong'>
                                        <Dot tone={tone(one.state)} />
                                        <bdi>{one.name}</bdi>
                                    </span>
                                    <Quiet>
                                        <Parts all={[one.user.name, one.domain, t('people.count', { count: one.people }), t('people.servers', { count: one.share.taken.servers })]} />
                                    </Quiet>
                                </span>
                                <span className='rese-end rese-quiet'>
                                    <bdi>{one.share.limits.memory === null ? t('bar.endless', { much: much('memory', one.share.taken.memory) }) : t('bar.taken', { much: much('memory', one.share.taken.memory), limit: much('memory', one.share.limits.memory) })}</bdi>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {card?.view === 'share' && (card.id === null || now) && <ShareCard seller={now ?? null} all={all} onClose={close} />}
            {now && card?.view === 'card' && <Card seller={now} onClose={close} go={(view) => setCard({ id: now.id, view })} />}
            {now && card?.view === 'state' && <StateCard seller={now} onClose={close} />}
            {now && card?.view === 'end' && <EndCard seller={now} onClose={close} />}
        </>
    );
}
