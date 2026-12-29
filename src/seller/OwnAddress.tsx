import { Button, Input } from '@pterodactyl/sdk';
import { useState } from 'react';
import { MINE, type Front } from '../api';
import { useSend } from '../hooks';
import { Ask, Copy, Dot, Field, Quiet, Wrong } from '../parts';
import { useWords } from '../words';

/** The own address: typed, entered as two records, looked at, and in use. */
export default function OwnAddress({ front }: { front: Front }) {
    const { t } = useWords();
    const { send, busy, error } = useSend();
    const [name, setName] = useState('');
    const [sure, setSure] = useState(false);
    const now = front.address;
    const may = front.state === 'open';
    const save = async () => {
        if (await send('put', `${MINE}/domain`, { name: name.trim(), version: front.version })) setName('');
    };
    return (
        <section className='rese-box'>
            <h2>{t('address.title')}</h2>
            {!now ? (
                <>
                    <Quiet>{t('address.about', { main: front.main.replace(/^https?:\/\//, '') })}</Quiet>
                    <Field label={t('address.name')} help={t('address.name_help')}>
                        {(id) => (
                            <div className='rese-line'>
                                <Input id={id} dir='ltr' inputMode='url' autoCapitalize='none' autoComplete='off' placeholder='panel.example.com' value={name} onChange={(event) => setName(event.target.value)} />
                                <Button disabled={!may || !name.includes('.')} isLoading={busy} onClick={() => void save()}>
                                    {t('address.use')}
                                </Button>
                            </div>
                        )}
                    </Field>
                </>
            ) : (
                <>
                    <p className='rese-state'>
                        <Dot tone={now.state === 'ready' ? 'good' : now.state === 'lost' ? 'bad' : 'wait'} />
                        <bdi className='rese-strong'>{now.name}</bdi>
                    </p>
                    <p>{t(`address.${now.state}`)}</p>
                    {now.looking && <Quiet>{t('address.looking')}</Quiet>}
                    {now.problem && <p className={now.state === 'lost' ? 'rese-wrong' : undefined}>{t(`address.why.${now.problem}`)}</p>}
                    {now.state === 'ready' && now.nodes > 0 && <p className='rese-wrong'>{t('address.console')}</p>}
                    {now.state !== 'ready' && (
                        <div className='rese-records'>
                            <Quiet>{t('address.records')}</Quiet>
                            <dl className='rese-bill'>
                                <div>
                                    <dt>TXT</dt>
                                    <dd>
                                        <Copy text={now.text.name} />
                                        <Copy text={now.text.value} />
                                    </dd>
                                </div>
                                {now.alias ? (
                                    <div>
                                        <dt>CNAME</dt>
                                        <dd>
                                            <Copy text={now.name} />
                                            <Copy text={now.alias} />
                                        </dd>
                                    </div>
                                ) : (
                                    now.addresses.map((one) => (
                                        <div key={one}>
                                            <dt>{one.includes(':') ? 'AAAA' : 'A'}</dt>
                                            <dd>
                                                <Copy text={now.name} />
                                                <Copy text={one} />
                                            </dd>
                                        </div>
                                    ))
                                )}
                            </dl>
                            {!now.alias && now.addresses.length === 0 && <p className='rese-wrong'>{t('address.no_target')}</p>}
                        </div>
                    )}
                    <div className='rese-buttons'>
                        <Button isSecondary isLoading={busy} disabled={now.looking} onClick={() => void send('post', `${MINE}/domain/look`, {})}>
                            {t('address.look')}
                        </Button>
                        <Button isSecondary disabled={busy} onClick={() => setSure(true)}>
                            {t('address.drop')}
                        </Button>
                    </div>
                </>
            )}
            <Wrong>{error}</Wrong>
            {sure && now && (
                <Ask
                    title={t('address.drop')}
                    onClose={() => setSure(false)}
                    busy={busy}
                    footer={
                        <Button.Danger isLoading={busy} onClick={async () => (await send('delete', `${MINE}/domain`, { version: front.version }, t('address.dropped'))) && setSure(false)}>
                            {t('address.drop')}
                        </Button.Danger>
                    }
                >
                    <p>{t('address.drop_text', { name: now.name })}</p>
                    <Wrong>{error}</Wrong>
                </Ask>
            )}
        </section>
    );
}
