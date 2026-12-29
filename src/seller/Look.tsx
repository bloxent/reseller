import { Button, http, Input, TextArea, toast } from '@pterodactyl/sdk';
import { useEffect, useRef, useState } from 'react';
import { MINE, why, type Front, type Look as Shown } from '../api';
import { useSend } from '../hooks';
import { Field, Quiet, Save, Wrong } from '../parts';
import { useWords } from '../words';
import OwnAddress from './OwnAddress';
import Preview from './Preview';

/** Two colours that go together, to start from. */
const PAIRS: [string, string][] = [['#3f7fbf', '#2b3440'], ['#e08a3c', '#2c2b45'], ['#3fa37a', '#23372f'], ['#c2577a', '#3b2a38'], ['#8a6fd1', '#2b2742'], ['#c9a227', '#33301f']];
const COLOUR = /^#[0-9a-f]{6}$/;

function Colour({ label, help, value, onChange }: { label: string; help: string; value: string; onChange: (value: string) => void }) {
    const [text, setText] = useState(value);
    useEffect(() => setText(value), [value]);
    return (
        <Field label={label} help={help}>
            {(id) => (
                <div className='rese-colour'>
                    <input type='color' aria-label={label} value={value} onChange={(event) => onChange(event.target.value.toLowerCase())} />
                    <Input
                        id={id}
                        dir='ltr'
                        maxLength={7}
                        value={text}
                        $hasError={!COLOUR.test(text)}
                        onChange={(event) => {
                            const next = event.target.value.trim().toLowerCase();
                            setText(next);
                            if (COLOUR.test(next)) onChange(next);
                        }}
                        onBlur={() => setText(value)}
                    />
                </div>
            )}
        </Field>
    );
}

function Picture({ label, help, url, icon, onChange }: { label: string; help: string; url: string | null; icon?: boolean; onChange: (picture: { id: string; url: string } | null) => void }) {
    const { t } = useWords();
    const file = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const send = async (chosen: File | undefined) => {
        if (!chosen) return;
        setBusy(true);
        setError('');
        try {
            const form = new FormData();
            form.append('file', chosen);
            if (icon) form.append('icon', '1');
            onChange((await http.post<{ id: string; url: string }>(`${MINE}/look/picture`, form)).data);
        } catch (problem) {
            setError(why(problem));
        } finally {
            setBusy(false);
            if (file.current) file.current.value = '';
        }
    };
    return (
        <Field label={label} help={help} error={error}>
            {(id) => (
                <div className='rese-picture'>
                    {url && <img src={url} alt='' data-icon={icon || undefined} />}
                    <input ref={file} id={id} type='file' tabIndex={-1} className='rese-hidden' accept='image/png,image/jpeg,image/webp' onChange={(event) => void send(event.target.files?.[0])} />
                    <Button isSecondary isLoading={busy} onClick={() => file.current?.click()}>
                        {t(url ? 'look.other' : 'look.choose')}
                    </Button>
                    {url && (
                        <Button isSecondary disabled={busy} onClick={() => onChange(null)}>
                            {t('look.none')}
                        </Button>
                    )}
                </div>
            )}
        </Field>
    );
}

/** The shop window: on one side what is chosen, on the other how everything looks with it at this moment. */
export default function Look({ front, setDirty }: { front: Front; setDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [now, setNow] = useState<Shown>(front.look);
    const [base, setBase] = useState({ look: front.look, version: front.version });
    const same = (a: Shown, b: Shown) => (['name', 'colour', 'ground', 'logo_id', 'icon_id', 'support', 'help'] as const).every((one) => a[one] === b[one]);
    const dirty = !same(now, base.look);
    // Something was saved here, elsewhere, or by somebody else. What is being typed stays; if the look itself has changed meanwhile the panel
    // refuses the old version and says so.
    if (base.version !== front.version && (!dirty || same(base.look, front.look) || same(now, front.look))) {
        setBase({ look: front.look, version: front.version });
        if (!dirty) setNow(front.look);
    }
    const undo = () => {
        setBase({ look: front.look, version: front.version });
        setNow(front.look);
    };
    useEffect(() => setDirty(dirty), [dirty]);
    const set = (more: Partial<Shown>) => setNow({ ...now, ...more });
    const save = async () => {
        if (!now.name.trim()) return toast.error(t('look.name_needed'));
        const { name, colour, ground, support, help } = now;
        if (await send('put', `${MINE}/look`, { version: base.version, name: name.trim(), colour, ground, logo: now.logo_id, icon: now.icon_id, support: support.trim(), help: help.trim() }, t('saved'))) setNow({ ...now, name: name.trim(), support: support.trim(), help: help.trim() });
    };
    return (
        <>
            <div className='rese-shop'>
                <section className='rese-box'>
                    <h2>{t('look.title')}</h2>
                    <Field label={t('look.name')} help={t('look.name_help')}>
                        {(id) => <Input id={id} maxLength={40} autoComplete='off' value={now.name} onChange={(event) => set({ name: event.target.value })} />}
                    </Field>
                    <Picture label={t('look.logo')} help={t('look.logo_help')} url={now.logo} onChange={(one) => set({ logo: one?.url ?? null, logo_id: one?.id ?? null })} />
                    <Picture label={t('look.icon')} help={t('look.icon_help')} icon url={now.icon} onChange={(one) => set({ icon: one?.url ?? null, icon_id: one?.id ?? null })} />
                    <div className='rese-pairs' role='group' aria-label={t('look.pairs')}>
                        {PAIRS.map(([colour, ground]) => (
                            <button key={colour} type='button' aria-label={`${colour}, ${ground}`} aria-pressed={now.colour === colour && now.ground === ground} style={{ background: `linear-gradient(135deg, ${ground} 50%, ${colour} 50%)` }} onClick={() => set({ colour, ground })} />
                        ))}
                    </div>
                    <div className='rese-fields'>
                        <Colour label={t('look.colour')} help={t('look.colour_help')} value={now.colour} onChange={(colour) => set({ colour })} />
                        <Colour label={t('look.ground')} help={t('look.ground_help')} value={now.ground} onChange={(ground) => set({ ground })} />
                    </div>
                    <Field label={t('look.support')} help={t('look.support_help')}>
                        {(id) => <Input id={id} dir='ltr' maxLength={191} autoComplete='off' value={now.support} onChange={(event) => set({ support: event.target.value })} />}
                    </Field>
                    <Field label={t('look.help')} help={t('look.help_help')}>
                        {(id) => <TextArea id={id} rows={4} maxLength={2000} value={now.help} onChange={(event) => set({ help: event.target.value })} />}
                    </Field>
                    <Wrong>{error}</Wrong>
                </section>
                <Preview look={now} front={front} />
            </div>
            {dirty && <Save busy={busy} onSave={() => void save()} onUndo={undo} />}
            <OwnAddress front={front} />
            <section className='rese-box'>
                <h2>{t('look.honest')}</h2>
                <Quiet>{t('look.honest_text')}</Quiet>
            </section>
        </>
    );
}
