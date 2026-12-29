import { useEffect, useState, type CSSProperties } from 'react';
import { http } from '@pterodactyl/sdk';
import { MINE, type Front, type Look } from '../api';
import { palette } from '../palette';
import { Dot, Quiet } from '../parts';
import { useWords } from '../words';

const views = ['signin', 'panel', 'letter'] as const;
const schemes = ['light', 'dark'] as const;

function Picks<T extends string>({ all, now, name, label, onChange }: { all: readonly T[]; now: T; name: (one: T) => string; label: string; onChange: (one: T) => void }) {
    return (
        <div className='rese-picks' role='group' aria-label={label}>
            {all.map((one) => (
                <button key={one} type='button' aria-pressed={one === now} onClick={() => onChange(one)}>
                    {name(one)}
                </button>
            ))}
        </div>
    );
}

/** The letter comes from the panel, drawn by the code that sends it. A moment after the last change, not with every letter typed. */
function LetterView({ look, scheme }: { look: Look; scheme: string }) {
    const { t } = useWords();
    const [html, setHtml] = useState('');
    useEffect(() => {
        let gone = false;
        const wait = setTimeout(() => {
            http.post<{ html: string }>(`${MINE}/look/letter`, { name: look.name.trim() || '-', colour: look.colour, ground: look.ground, logo: look.logo_id, support: look.support, scheme }).then(
                (answer) => gone || setHtml(answer.data.html),
                () => gone || setHtml('')
            );
        }, 350);
        return () => {
            gone = true;
            clearTimeout(wait);
        };
    }, [look, scheme]);
    // Without any right: nothing in it can run or reach the page around it.
    return <iframe title={t('preview.letter')} sandbox='' srcDoc={html} />;
}

/** How everything looks with what is chosen at this moment, before it is saved. The servers in it are the seller's own. */
export default function Preview({ look, front }: { look: Look; front: Front }) {
    const { t, much } = useWords();
    const [view, setView] = useState<(typeof views)[number]>('signin');
    const [scheme, setScheme] = useState<(typeof schemes)[number]>('dark');
    const [phone, setPhone] = useState(false);
    const c = palette(look.colour, look.ground)[scheme];
    const name = look.name.trim() || t('look.name');
    const address = front.address?.state === 'ready' ? front.address.name : front.main.replace(/^https?:\/\//, '');
    const style = Object.fromEntries(Object.entries(c).map(([part, value]) => [`--shop-${part}`, value])) as CSSProperties;
    const brand = (
        <span className='rese-brand'>
            {look.logo && <img src={look.logo} alt='' />}
            <b>{name}</b>
        </span>
    );
    const servers = front.servers.filter((one) => one.step === 'ready').slice(0, 4);
    return (
        <section className='rese-box rese-preview'>
            <h2>{t('preview.title')}</h2>
            <div className='rese-line'>
                <Picks all={views} now={view} name={(one) => t(`preview.${one}`)} label={t('preview.title')} onChange={setView} />
                <Picks all={schemes} now={scheme} name={(one) => t(`preview.${one}`)} label={t('preview.scheme')} onChange={setScheme} />
                <Picks all={['wide', 'phone'] as const} now={phone ? 'phone' : 'wide'} name={(one) => t(`preview.${one}`)} label={t('preview.width')} onChange={(one) => setPhone(one === 'phone')} />
            </div>
            <div className='rese-window' data-phone={phone || undefined} style={style}>
                <div className='rese-bar-top' aria-hidden>
                    {(look.icon ?? look.logo) && <img src={(look.icon ?? look.logo)!} alt='' />}
                    <span>{name}</span>
                    <bdi>{address}</bdi>
                </div>
                {view === 'letter' ? (
                    <LetterView look={look} scheme={scheme} />
                ) : view === 'signin' ? (
                    <div className='rese-signin'>
                        {brand}
                        <div className='rese-sheet'>
                            <span>{t('preview.user')}</span>
                            <i />
                            <span>{t('preview.password')}</span>
                            <i />
                            <strong>{t('preview.enter')}</strong>
                        </div>
                    </div>
                ) : (
                    <div className='rese-panel'>
                        <div className='rese-side'>
                            {brand}
                            <span data-on>{t('preview.servers')}</span>
                            <span>{t('preview.account')}</span>
                            <span>{t('help.title')}</span>
                        </div>
                        <div className='rese-main'>
                            {servers.length ? (
                                servers.map((one) => (
                                    <div key={one.id} className='rese-sheet'>
                                        <span className='rese-state'>
                                            <Dot tone={one.state === 'open' ? 'good' : 'bad'} />
                                            <b>{one.name}</b>
                                        </span>
                                        <small>{one.address ?? much('memory', one.size.memory)}</small>
                                    </div>
                                ))
                            ) : (
                                <div className='rese-sheet'>{t('servers.none')}</div>
                            )}
                            <strong>{t('preview.button')}</strong>
                            <em>{t('preview.link')}</em>
                        </div>
                    </div>
                )}
            </div>
            <Quiet>{t('preview.text')}</Quiet>
        </section>
    );
}
