import { Button, Checkbox, Input } from '@pterodactyl/sdk';
import { useState } from 'react';
import { MINE, type Front, type Plan } from '../api';
import { useSend } from '../hooks';
import { Ask, Empty, Field, Has, Parts, Quiet, Wrong } from '../parts';
import { SizeFields, whole, type Typed } from '../Share';
import { useWords } from '../words';

function Card({ plan, front, onClose }: { plan: Plan | null; front: Front; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [name, setName] = useState(plan?.name ?? '');
    const [text, setText] = useState(plan?.text ?? '');
    const [size, setSize] = useState<Typed>(plan?.size ?? { memory: 2048, cpu: 100, disk: 5120, ports: 0, databases: 0, backups: 1 });
    const [eggs, setEggs] = useState<number[]>(plan?.eggs.filter((id) => front.eggs.some((one) => one.id === id)) ?? []);
    const [sure, setSure] = useState(false);
    const may = front.state === 'open';
    if (sure && plan) {
        return (
            <Ask
                title={t('plans.drop')}
                onClose={onClose}
                busy={busy}
                footer={
                    <Button.Danger isLoading={busy} onClick={async () => (await send('delete', `${MINE}/plans/${plan.id}`, {}, t('plans.dropped'))) && onClose()}>
                        {t('plans.drop')}
                    </Button.Danger>
                }
            >
                <p>{t('plans.drop_text', { name: plan.name })}</p>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            wide
            title={plan ? t('plans.change') : t('plans.new')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!may || !name.trim() || !whole(size)} isLoading={busy} onClick={async () => (await send(plan ? 'put' : 'post', `${MINE}/plans${plan ? `/${plan.id}` : ''}`, { name: name.trim(), text: text.trim(), size, eggs, version: plan?.version }, t('saved'))) && onClose()}>
                    {t('save')}
                </Button>
            }
        >
            <Field label={t('plans.name')}>{(id) => <Input id={id} maxLength={60} autoComplete='off' value={name} onChange={(event) => setName(event.target.value)} />}</Field>
            <Field label={t('plans.text')}>{(id) => <Input id={id} maxLength={300} autoComplete='off' value={text} onChange={(event) => setText(event.target.value)} />}</Field>
            <SizeFields size={size} onChange={setSize} />
            {front.eggs.length > 1 && (
                <fieldset className='rese-field'>
                    <legend className='rese-label'>{t('plans.eggs')}</legend>
                    <Quiet>{t('plans.eggs_help')}</Quiet>
                    <div className='rese-ticks'>
                        {front.eggs.map((one) => (
                            <label key={one.id} className='rese-tick'>
                                <Checkbox checked={eggs.includes(one.id)} onChange={(on: boolean) => setEggs(on ? [...eggs, one.id] : eggs.filter((id) => id !== one.id))} />
                                <span>{one.name}</span>
                            </label>
                        ))}
                    </div>
                </fieldset>
            )}
            {plan && (
                <div className='rese-buttons'>
                    <Button isSecondary disabled={!may || busy} onClick={() => setSure(true)}>
                        {t('plans.drop')}
                    </Button>
                </div>
            )}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

export default function Plans({ front }: { front: Front }) {
    const { t } = useWords();
    const [card, setCard] = useState<number | 'new' | null>(null);
    const now = typeof card === 'number' ? front.plans.find((one) => one.id === card) : undefined;
    return (
        <>
            <div className='rese-line'>
                <Quiet>{t('plans.about')}</Quiet>
                <Button disabled={front.state !== 'open'} onClick={() => setCard('new')}>
                    {t('plans.new')}
                </Button>
            </div>
            {front.plans.length === 0 ? (
                <Empty title={t('plans.none')} />
            ) : (
                <ul className='rese-list'>
                    {front.plans.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='rese-row rese-press' onClick={() => setCard(one.id)}>
                                <span className='rese-tight'>
                                    <span className='rese-strong'>
                                        <bdi>{one.name}</bdi>
                                    </span>
                                    <Quiet>
                                        <Parts all={[one.text, ...one.eggs.map((id) => front.eggs.find((egg) => egg.id === id)?.name)]} />
                                    </Quiet>
                                    <Has size={one.size} />
                                </span>
                                <span className='rese-end rese-quiet'>{t('plans.used', { count: front.servers.filter((server) => server.plan === one.id).length })}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {(card === 'new' || now) && <Card key={String(card)} plan={now ?? null} front={front} onClose={() => setCard(null)} />}
        </>
    );
}
