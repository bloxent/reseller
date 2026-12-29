import { Button, Input, Select, TextArea } from '@pterodactyl/sdk';
import { useState } from 'react';
import { MINE, type Front, type Invited, type Person } from '../api';
import { useSend } from '../hooks';
import { Ask, Dot, Empty, Field, Parts, Quiet, Wrong } from '../parts';
import type { SellerTab } from '../Seller';
import { useWords } from '../words';

export const LANGUAGES: [string, string][] = [['en', 'English'], ['ar', 'العربية'], ['de', 'Deutsch'], ['fr', 'Français'], ['es', 'Español'], ['ru', 'Русский'], ['zh-Hans', '简体中文']];

function Invite({ onClose }: { onClose: () => void }) {
    const { t, locale } = useWords();
    const { send, busy, error } = useSend();
    const [asked, setAsked] = useState({ email: '', first: '', last: '', language: LANGUAGES.find(([id]) => id.slice(0, 2) === locale.slice(0, 2))?.[0] ?? 'en', note: '' });
    const ready = /^\S+@\S+$/.test(asked.email.trim()) && asked.first.trim() && asked.last.trim();
    const go = async () => {
        if (await send('post', `${MINE}/people`, { ...asked, email: asked.email.trim() }, t('people.sent'))) onClose();
    };
    const set = (what: keyof typeof asked) => (event: { target: { value: string } }) => setAsked({ ...asked, [what]: event.target.value });
    return (
        <Ask
            title={t('people.invite')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!ready} isLoading={busy} onClick={() => void go()}>
                    {t('people.send')}
                </Button>
            }
        >
            <Field label={t('people.email')} help={t('people.email_help')}>
                {(id) => <Input id={id} type='email' dir='ltr' autoComplete='off' maxLength={191} value={asked.email} onChange={set('email')} />}
            </Field>
            <div className='rese-fields'>
                <Field label={t('people.first')}>{(id) => <Input id={id} autoComplete='off' maxLength={100} value={asked.first} onChange={set('first')} />}</Field>
                <Field label={t('people.last')}>{(id) => <Input id={id} autoComplete='off' maxLength={100} value={asked.last} onChange={set('last')} />}</Field>
            </div>
            <Field label={t('people.language')}>{(id) => <Select id={id} value={asked.language} onChange={(language) => setAsked({ ...asked, language: String(language) })} options={LANGUAGES.map(([value, label]) => ({ value, label }))} />}</Field>
            <Field label={t('people.note')} help={t('people.note_help')}>
                {(id) => <Input id={id} maxLength={300} value={asked.note} onChange={set('note')} />}
            </Field>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

function Card({ person, front, onClose, open }: { person: Person; front: Front; onClose: () => void; open: (tab: SellerTab, more?: Record<string, string | number>) => void }) {
    const { t, day } = useWords();
    const { send, busy, error } = useSend();
    const [note, setNote] = useState(person.note);
    const [name, setName] = useState<string | null>(null);
    const may = front.state === 'open';
    const mine = front.servers.filter((one) => one.person === person.id);
    const remove = person.ends ? 'people.remove' : 'people.part';
    if (name !== null) {
        return (
            <Ask
                title={t(remove)}
                onClose={onClose}
                busy={busy}
                kept
                footer={
                    <Button.Danger disabled={name.trim() !== person.name} isLoading={busy} onClick={async () => (await send('delete', `${MINE}/people/${person.id}`, { name, account: person.ends }, t(person.ends ? 'people.removed' : 'people.parted'))) && onClose()}>
                        {t(remove)}
                    </Button.Danger>
                }
            >
                <p>{t(`${remove}_text`, { name: person.name })}</p>
                <Field label={t('type_name', { name: person.name })}>{(id) => <Input id={id} dir='ltr' autoComplete='off' value={name} onChange={(event) => setName(event.target.value)} />}</Field>
                <Wrong>{error}</Wrong>
            </Ask>
        );
    }
    return (
        <Ask
            title={person.full || person.name}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={note.trim() === person.note} isLoading={busy} onClick={async () => (await send('put', `${MINE}/people/${person.id}`, { note }, t('saved'))) && onClose()}>
                    {t('save')}
                </Button>
            }
        >
            <Quiet>
                <Parts all={[person.name, person.email, t('people.since', { day: day(person.since) })]} />
            </Quiet>
            {person.guest && <Quiet>{t('people.guest')}</Quiet>}
            <Field label={t('people.note')} help={t('people.note_help')}>
                {(id) => <TextArea id={id} rows={2} maxLength={300} value={note} onChange={(event) => setNote(event.target.value)} />}
            </Field>
            {mine.length > 0 && (
                <ul className='rese-list'>
                    {mine.map((one) => (
                        <li key={one.id} className='rese-row'>
                            <span>
                                <bdi>{one.name}</bdi>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            <div className='rese-buttons'>
                <Button isSecondary disabled={!may || busy} onClick={() => open('servers', { person: person.id, make: 1 })}>
                    {t('servers.new')}
                </Button>
                <Button isSecondary disabled={!may || busy} onClick={() => void send('post', `${MINE}/people/${person.id}/again`, {}, t('people.sent'))}>
                    {t('people.again')}
                </Button>
                <Button isSecondary disabled={!may || busy || mine.length > 0} onClick={() => setName('')}>
                    {t(remove)}
                </Button>
            </div>
            {mine.length > 0 && <Quiet>{t('people.has_servers')}</Quiet>}
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

/** Not accepted yet. More than that the panel does not know, and says it the same way for every address. */
function Waiting({ one, may, onClose }: { one: Invited; may: boolean; onClose: () => void }) {
    const { t, day } = useWords();
    const { send, busy, error } = useSend();
    const url = `${MINE}/invitations/${one.id}`;
    return (
        <Ask
            title={one.full}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!may} isLoading={busy} onClick={async () => (await send('post', `${url}/again`, {}, t('people.sent'))) && onClose()}>
                    {t('people.again')}
                </Button>
            }
        >
            <p className='rese-state'>
                <Dot tone='wait' />
                <span>{t('people.waiting')}</span>
            </p>
            <Quiet>
                <Parts all={[one.email, t('people.invited', { day: day(one.since) }), one.note]} />
            </Quiet>
            <p>{t('people.waiting_text')}</p>
            <div className='rese-buttons'>
                <Button isSecondary disabled={!may || busy} onClick={async () => (await send('delete', url, {}, t('people.withdrawn'))) && onClose()}>
                    {t('people.withdraw')}
                </Button>
            </div>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

export default function People({ front, open }: { front: Front; open: (tab: SellerTab, more?: Record<string, string | number>) => void }) {
    const { t } = useWords();
    const [what, setWhat] = useState('');
    const [card, setCard] = useState<number | 'new' | null>(null);
    const [waiting, setWaiting] = useState<number | null>(null);
    const fits = (...all: string[]) => all.join(' ').toLowerCase().includes(what.trim().toLowerCase());
    const found = front.people.filter((one) => fits(one.name, one.full, one.email, one.note));
    const invited = front.invited.filter((one) => fits(one.full, one.email, one.note));
    const all = front.people.length + front.invited.length;
    const wait = front.invited.find((one) => one.id === waiting);
    const now = typeof card === 'number' ? front.people.find((one) => one.id === card) : undefined;
    return (
        <>
            <div className='rese-line'>
                {all > 5 ? <Input className='rese-search' type='search' aria-label={t('search')} placeholder={t('search')} value={what} onChange={(event) => setWhat(event.target.value)} /> : <Quiet>{t('people.about')}</Quiet>}
                <Button disabled={front.state !== 'open'} onClick={() => setCard('new')}>
                    {t('people.invite')}
                </Button>
            </div>
            {all === 0 ? (
                <Empty title={t('people.none')} />
            ) : found.length + invited.length === 0 ? (
                <Empty title={t('nothing_found')} />
            ) : (
                <ul className='rese-list'>
                    {invited.map((one) => (
                        <li key={`invited-${one.id}`}>
                            <button type='button' className='rese-row rese-press' onClick={() => setWaiting(one.id)}>
                                <span className='rese-tight'>
                                    <span className='rese-strong'>
                                        <bdi>{one.full}</bdi>
                                    </span>
                                    <Quiet>
                                        <Parts all={[one.email, one.note]} />
                                    </Quiet>
                                </span>
                                <span className='rese-end rese-quiet rese-state'>
                                    <Dot tone='wait' />
                                    {t('people.waiting')}
                                </span>
                            </button>
                        </li>
                    ))}
                    {found.map((one) => (
                        <li key={one.id}>
                            <button type='button' className='rese-row rese-press' onClick={() => setCard(one.id)}>
                                <span className='rese-tight'>
                                    <span className='rese-strong'>
                                        <bdi>{one.full || one.name}</bdi>
                                    </span>
                                    <Quiet>
                                        <Parts all={[one.email, one.note]} />
                                    </Quiet>
                                </span>
                                <span className='rese-end rese-quiet'>{t('people.servers', { count: one.servers })}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {card === 'new' && <Invite onClose={() => setCard(null)} />}
            {wait && <Waiting key={wait.id} one={wait} may={front.state === 'open'} onClose={() => setWaiting(null)} />}
            {now && <Card key={now.id} person={now} front={front} onClose={() => setCard(null)} open={open} />}
        </>
    );
}
