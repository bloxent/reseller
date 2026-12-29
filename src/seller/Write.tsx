import { Button, Checkbox, Input, TextArea } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { get, key, MINE, type Front } from '../api';
import { useSend } from '../hooks';
import { Ask, Choices, Empty, Field, Parts, Pending, Quiet, Wrong } from '../parts';
import { useWords } from '../words';

interface Message {
    id: number;
    title: string;
    text: string;
    many: number;
    all: boolean;
    letter: boolean;
    going: boolean;
    at: number;
}

function New({ front, onClose }: { front: Front; onClose: () => void }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [press] = useState(key);
    const [title, setTitle] = useState('');
    const [text, setText] = useState('');
    const [to, setTo] = useState<'all' | 'some'>('all');
    const [people, setPeople] = useState<number[]>([]);
    const [letter, setLetter] = useState(true);
    return (
        <Ask
            wide
            title={t('write.new')}
            onClose={onClose}
            busy={busy}
            footer={
                <Button disabled={!title.trim() || !text.trim() || (to === 'some' && !people.length)} isLoading={busy} onClick={async () => (await send('post', `${MINE}/messages`, { press, title: title.trim(), text: text.trim(), people: to === 'all' ? null : people, letter }, t('write.sent'))) && onClose()}>
                    {t('write.send')}
                </Button>
            }
        >
            <Field label={t('write.title')}>{(id) => <Input id={id} maxLength={150} value={title} onChange={(event) => setTitle(event.target.value)} />}</Field>
            <Field label={t('write.text')}>{(id) => <TextArea id={id} rows={7} maxLength={5000} value={text} onChange={(event) => setText(event.target.value)} />}</Field>
            <Choices label={t('write.to')} now={to} onChange={setTo} columns all={[{ id: 'all', name: t('write.all') }, { id: 'some', name: t('write.some') }]} />
            {to === 'some' && (
                <div className='rese-ticks rese-scroll' role='group' aria-label={t('write.some')}>
                    {front.people.map((one) => (
                        <label key={one.id} className='rese-tick'>
                            <Checkbox checked={people.includes(one.id)} onChange={(on: boolean) => setPeople(on ? [...people, one.id] : people.filter((id) => id !== one.id))} />
                            <span>{one.full || one.name}</span>
                        </label>
                    ))}
                </div>
            )}
            <label className='rese-tick'>
                <Checkbox checked={letter} onChange={setLetter} />
                <span>{t('write.letter')}</span>
            </label>
            <Wrong>{error}</Wrong>
        </Ask>
    );
}

export default function Write({ front }: { front: Front }) {
    const { t, moment } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['rese', 'messages'], queryFn: () => get<{ messages: Message[] }>(`${MINE}/messages`), refetchInterval: ({ state }) => (state.data?.messages.some((one) => one.going) ? 5000 : false) });
    const { send, busy, error: wrong } = useSend();
    const [writing, setWriting] = useState(false);
    return (
        <>
            <div className='rese-line'>
                <Quiet>{t(front.people.length ? 'write.about' : 'people.none')}</Quiet>
                <Button disabled={front.state !== 'open' || !front.people.length} onClick={() => setWriting(true)}>
                    {t('write.new')}
                </Button>
            </div>
            <Wrong>{wrong}</Wrong>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.messages.length === 0 ? (
                <Empty title={t('write.none')} />
            ) : (
                data.messages.map((one) => (
                    <details key={one.id} className='rese-box rese-fold'>
                        <summary>
                            <span className='rese-tight'>
                                <bdi className='rese-strong'>{one.title}</bdi>
                                <Quiet>
                                    <Parts all={[moment(one.at), t('write.many', { count: one.many }), one.going ? t('write.going') : one.letter ? null : t('write.page_only')]} />
                                </Quiet>
                            </span>
                        </summary>
                        <p className='rese-pre'>{one.text}</p>
                        <div className='rese-buttons'>
                            <Button isSecondary disabled={busy || one.going} onClick={() => void send('delete', `${MINE}/messages/${one.id}`, {}, t('write.dropped'))}>
                                {t('write.drop')}
                            </Button>
                        </div>
                    </details>
                ))
            )}
            {writing && <New front={front} onClose={() => setWriting(false)} />}
        </>
    );
}
