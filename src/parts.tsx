import { Button, Dialog, Input, Spinner, useNavigationBlocker, usePanelNavigate, type PanelDestination } from '@pterodactyl/sdk';
import { Fragment, useEffect, useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { why, type Size } from './api';
import { typed } from './typed';
import { useWords } from './words';
import { mark } from './mark';

type Tone = 'good' | 'wait' | 'bad' | 'quiet';
export const Dot = ({ tone }: { tone: Tone }) => <span aria-hidden className='rese-dot' data-tone={tone} />;
/** Parts of one line with commas between. Each keeps its own direction, so an English name in an Arabic line does not mix the others up. */
export const Parts = ({ all }: { all: (string | null | undefined)[] }) => {
    const { t } = useWords();
    return all.filter(Boolean).map((one, at) => (
        <Fragment key={at}>
            {at > 0 && t('comma')}
            <bdi>{one}</bdi>
        </Fragment>
    ));
};
export const Quiet = ({ children, id }: { children: ReactNode; id?: string }) => (
    <p id={id} className='rese-quiet'>
        {children}
    </p>
);
/** What went wrong. In a long card it is brought into sight. */
export function Wrong({ children }: { children: ReactNode }) {
    const line = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (children) line.current?.scrollIntoView({ block: 'nearest' });
    }, [children]);
    return children ? (
        <p ref={line} role='alert' className='rese-wrong'>
            {children}
        </p>
    ) : null;
}

/** Loading, or what went wrong with a way to try again. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();
    return error ? (
        <div role='alert' className='rese-box rese-line'>
            <p>{why(error)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </div>
    ) : (
        <div className='rese-wait'>
            <Spinner centered />
        </div>
    );
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
    return (
        <div className='rese-box rese-empty'>
            <p className='rese-strong'>{title}</p>
            {children}
        </div>
    );
}

/** A dialog that runs the way its words run. */
export function Ask({ title, onClose, busy, children, footer, wide, kept }: { title: string; onClose: () => void; busy?: boolean; children: ReactNode; footer: ReactNode; wide?: boolean; kept?: boolean }) {
    const { dir, t } = useWords();
    const typed = useRef(new Map<HTMLInputElement | HTMLTextAreaElement, string>());
    const [leaving, setLeaving] = useState<((yes: boolean) => void) | null>(null);
    // Escape, the sign above and the browser's way back do not throw away what somebody wrote. `kept`: it is remembered anyway.
    // `busy`: it is being sent, and going on to the next page is then the end of it, not a loss.
    const wrote = () => !kept && !busy && [...typed.current].some(([field, before]) => field.value !== before && field.value.trim() !== '');
    const question = () => new Promise<boolean>((answer) => setLeaving(() => answer));
    const decide = (yes: boolean) => {
        // Thrown away: closing goes back to the address without the card, and must not ask once more.
        if (yes) typed.current.clear();
        leaving?.(yes);
        setLeaving(null);
    };
    useNavigationBlocker(wrote, { message: t('leave'), confirm: question });
    const close = async () => {
        if (leaving) return decide(false);
        if (!wrote() || (await question())) onClose();
    };
    return (
        <Dialog
            open
            onClose={() => void close()}
            preventExternalClose={busy}
            title={
                <span dir={dir} className='rese-title'>
                    <bdi>{title}</bdi>
                </span>
            }
        >
            <div
                dir={dir}
                ref={mark} className='rese-ask'
                data-wide={wide || undefined}
                onInputCapture={({ target }) => {
                    if ((target instanceof HTMLTextAreaElement || (target instanceof HTMLInputElement && !['checkbox', 'radio', 'file'].includes(target.type))) && !typed.current.has(target)) {
                        typed.current.set(target, target.defaultValue);
                    }
                }}
            >
                {children}
            </div>
            <Dialog.Footer>
                {leaving ? (
                    <div dir={dir} className='rese-leave' role='alert'>
                        <p>{t('leave')}</p>
                        <div className='rese-buttons'>
                            <Button isSecondary onClick={() => decide(true)}>
                                {t('leave_yes')}
                            </Button>
                            <Button onClick={() => decide(false)}>{t('leave_no')}</Button>
                        </div>
                    </div>
                ) : (
                    footer
                )}
            </Dialog.Footer>
        </Dialog>
    );
}

/** A field whose name is only heard: what stands around it says it to the eye. */
export function Heard({ label, children }: { label: string; children: (id: string) => ReactNode }) {
    const id = useId();
    return (
        <div>
            <label className='rese-hidden' htmlFor={id}>
                {label}
            </label>
            {children(id)}
        </div>
    );
}

/** A label, its field, and what is wrong with it or helps with it. */
export function Field({ label, help, error, children }: { label: string; help?: ReactNode; error?: string; children: (id: string) => ReactNode }) {
    const id = useId();
    return (
        <div className='rese-field'>
            <label className='rese-label' htmlFor={id}>
                {label}
            </label>
            {children(id)}
            {error ? <Wrong>{error}</Wrong> : help && <Quiet>{help}</Quiet>}
        </div>
    );
}

export function Tabs<T extends string>({ all, now, label, onChange }: { all: { id: T; name: string; count?: number }[]; now: T; label: string; onChange: (id: T) => void }) {
    const list = useRef<HTMLDivElement>(null);
    // On a phone the row is longer than the page: whoever comes by a link still sees where they are. Only the row moves, never the page.
    useEffect(() => {
        const show = () => {
            const row = list.current;
            const tab = row?.querySelector<HTMLElement>('[aria-selected=true]');
            if (!row || !tab) return;
            const [outer, inner] = [row.getBoundingClientRect(), tab.getBoundingClientRect()];
            if (inner.left < outer.left || inner.right > outer.right) row.scrollLeft += inner.left + inner.width / 2 - outer.left - outer.width / 2;
        };
        show();
        // The letters may still be on their way, and make the row longer when they come.
        void document.fonts?.ready.then(show);
    }, [now]);
    const keys = (event: KeyboardEvent, place: number) => {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        const forward = event.key === (getComputedStyle(event.currentTarget).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        const next = (place + (forward ? 1 : -1) + all.length) % all.length;
        onChange(all[next]!.id);
        list.current?.querySelectorAll<HTMLElement>('[role=tab]')[next]?.focus();
    };
    return (
        <div ref={list} role='tablist' aria-label={label} className='rese-tabs'>
            {all.map((tab, place) => (
                <button key={tab.id} type='button' role='tab' id={`rese-tab-${tab.id}`} aria-controls='rese-panel' aria-selected={tab.id === now} tabIndex={tab.id === now ? 0 : -1} className='rese-tab' onClick={() => onChange(tab.id)} onKeyDown={(event) => keys(event, place)}>
                    {tab.name}
                    {!!tab.count && <span className='rese-count'>{tab.count}</span>}
                </button>
            ))}
        </div>
    );
}

/** One of several: the chosen one has the border of the theme's colour. */
export function Choices<T extends string | number>({ label, all, now, onChange, columns }: { label: string; all: { id: T; name: ReactNode; text?: ReactNode }[]; now: T | null; onChange: (id: T) => void; columns?: boolean }) {
    const name = useId();
    return (
        <fieldset className='rese-field'>
            <legend className='rese-label'>{label}</legend>
            <div className='rese-choices' data-columns={columns || undefined}>
                {all.map((one) => (
                    <label key={one.id} className='rese-choice' data-on={one.id === now || undefined}>
                        <input type='radio' className='rese-hidden' name={name} checked={one.id === now} onChange={() => onChange(one.id)} />
                        <span className='rese-strong'>{one.name}</span>
                        {one.text && <span className='rese-quiet'>{one.text}</span>}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** What a server has, as short words: "4 GB memory". What there is none of is left out. */
export function Has({ size }: { size: Partial<Size> }) {
    const { t, much } = useWords();
    return (
        <ul className='rese-has'>
            {(['memory', 'cpu', 'disk', 'databases', 'backups', 'ports'] as const)
                .filter((what) => (size[what] ?? 0) > 0)
                .map((what) => (
                    <li key={what}>{what === 'memory' || what === 'disk' || what === 'cpu' ? t(`has.${what}`, { size: much(what, size[what]!) }) : t(`has.${what}`, { count: size[what]! })}</li>
                ))}
        </ul>
    );
}

/** Memory and disk in gigabytes, processor in percent. It keeps what was typed. `free`: an empty field means no limit, and what is no number is handed on as NaN. */
export function Much({ id, what, value, onChange, free, name }: { id?: string; what: 'memory' | 'disk' | 'cpu' | 'count'; value: number | null; onChange: (value: number | null) => void; free?: boolean; name?: string }) {
    const { t, gigabyte } = useWords();
    const big = what === 'memory' || what === 'disk';
    const show = (one: number | null) => (one === null ? '' : String(big ? Math.round((one / 1024) * 1000) / 1000 : one));
    // Where a limit has to be there a missing one is as wrong as a word.
    const read = (text: string) => {
        const got = typed(text, big);
        return !free && Number.isNaN(got) ? null : got;
    };
    const [text, setText] = useState(show(value));
    const [seen, setSeen] = useState(value);
    if (!Object.is(value, seen)) {
        setSeen(value);
        if (!Object.is(value, read(text))) setText(show(value));
    }
    return (
        <div className='rese-amount'>
            <Input
                id={id}
                aria-label={name}
                dir='ltr'
                inputMode='decimal'
                autoComplete='off'
                placeholder={free ? t('no_limit') : undefined}
                $hasError={free ? Number.isNaN(read(text)) : read(text) === null}
                value={text}
                onChange={(event) => {
                    setText(event.target.value);
                    const next = read(event.target.value);
                    setSeen(next);
                    onChange(next);
                }}
            />
            {what !== 'count' && <bdi>{big ? gigabyte : '%'}</bdi>}
        </div>
    );
}

/** The bar that saves a page. */
export function Save({ busy, onSave, onUndo }: { busy: boolean; onSave: () => void; onUndo: () => void }) {
    const { t } = useWords();
    return (
        <div className='rese-box rese-line rese-save' role='status'>
            <p>{t('unsaved')}</p>
            <div className='rese-buttons'>
                <Button isSecondary disabled={busy} onClick={onUndo}>
                    {t('undo')}
                </Button>
                <Button isLoading={busy} onClick={onSave}>
                    {t('save')}
                </Button>
            </div>
        </div>
    );
}

/** A button that leads to another page of the panel. */
export function Go({ destination, isSecondary, children }: { destination: PanelDestination; isSecondary?: boolean; children: ReactNode }) {
    const go = usePanelNavigate();
    return (
        <Button isSecondary={isSecondary} onClick={() => void go(destination)}>
            {children}
        </Button>
    );
}

/** What somebody has chosen, row by row, before it is sent. */
export function Bill({ rows }: { rows: { name: ReactNode; value: ReactNode }[] }) {
    return (
        <dl className='rese-bill'>
            {rows.map((row, place) => (
                <div key={place}>
                    <dt>{row.name}</dt>
                    <dd>{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** A text that somebody has to enter elsewhere, and a button that takes it along. */
export function Copy({ text, block }: { text: string; block?: boolean }) {
    const { t } = useWords();
    const [done, setDone] = useState(false);
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(text);
            setDone(true);
            setTimeout(() => setDone(false), 1500);
        } catch {
            // Without a certificate the browser gives nobody the clipboard: the text can be marked by hand.
        }
    };
    return (
        <span className='rese-copy' data-block={block || undefined}>
            {block ? <pre dir='ltr'>{text}</pre> : <code dir='ltr'>{text}</code>}
            <button type='button' onClick={() => void copy()}>
                {t(done ? 'copied' : 'copy')}
            </button>
        </span>
    );
}
