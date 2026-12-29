import { Input, Switch, TextArea } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ADMIN, get, type OwnAddress } from '../api';
import { useSend } from '../hooks';
import { Choices, Copy, Dot, Field, Pending, Quiet, Save, Wrong } from '../parts';
import { useWords } from '../words';

interface Says {
    main: string;
    targets: string[];
    options: { target: string[]; alias: string; approve: boolean; people: number };
    proxy: boolean;
    captcha: boolean;
    sellers: { id: number; name: string; domain: string; approved: boolean; state: OwnAddress['state']; problem: string | null; nodes: { id: number; name: string; open: boolean | null }[] }[];
}

const caddy = (main: string) => `{
    on_demand_tls {
        ask https://${main}/api/client/extensions/reseller/ask
    }
}

https:// {
    tls {
        on_demand
    }
    # From here on the same lines as in the block of your panel:
    # root, encode, php_fastcgi and file_server
}`;
const nginx = (name: string) => `server {
    listen 80;
    listen 443 ssl;
    server_name ${name};
    ssl_certificate /etc/letsencrypt/live/${name}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/${name}/privkey.pem;
    # From here on the same lines as in the block of your panel:
    # root, index, client_max_body_size, location / and location ~ \\.php$
}`;

/** What the owner does for own addresses, once for all sellers, and what still shows whose machines these are. */
export default function Addresses({ setDirty }: { setDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['rese-admin', 'addresses'], queryFn: () => get<Says>(`${ADMIN}/addresses`) });
    const { send, busy, error: wrong } = useSend();
    const [typed, setTyped] = useState<{ target: string; alias: string; people: string } | null>(null);
    const [server, setServer] = useState<'caddy' | 'nginx'>('nginx');
    const kept = data && { target: data.options.target.join('\n'), alias: data.options.alias, people: String(data.options.people) };
    const now = typed ?? kept;
    const dirty = !!typed && !!kept && (typed.target !== kept.target || typed.alias !== kept.alias || typed.people !== kept.people);
    useEffect(() => setDirty(dirty), [dirty]);
    if (!data || !now) return <Pending error={error} again={() => void refetch()} />;
    const save = async () => {
        if (await send('put', `${ADMIN}/options`, { target: now.target.split(/[\s,]+/).filter(Boolean), alias: now.alias.trim(), people: Number(now.people) || 0 }, t('saved'))) {
            await refetch();
            setTyped(null);
        }
    };
    const put = async (url: string, what: object) => void ((await send('put', `${ADMIN}/${url}`, what, t('saved'))) && (await refetch()));
    const origins = data.sellers.filter((one) => one.nodes.some((node) => node.open === false));
    const first = data.sellers[0]?.domain ?? 'panel.example.com';
    return (
        <>
            <section className='rese-box'>
                <h2>{t('web.title')}</h2>
                <Quiet>{t('web.text')}</Quiet>
                <Choices label={t('web.server')} now={server} onChange={setServer} columns all={[{ id: 'nginx', name: 'nginx', text: t('web.nginx') }, { id: 'caddy', name: 'Caddy', text: t('web.caddy') }]} />
                {server === 'nginx' ? (
                    <>
                        <Copy block text={`certbot certonly --nginx -d ${first}`} />
                        <Copy block text={nginx(first)} />
                    </>
                ) : (
                    <Copy block text={caddy(data.main)} />
                )}
                {data.proxy && <Quiet>{t('web.proxy')}</Quiet>}
                {data.captcha && <Quiet>{t('web.captcha')}</Quiet>}
            </section>
            <section className='rese-box'>
                <h2>{t('web.names')}</h2>
                <Quiet>{t('web.approve_text')}</Quiet>
                <Switch checked={data.options.approve} disabled={busy} onChange={(approve: boolean) => put('options', { approve })} label={t('web.approve')} description={data.options.approve ? undefined : t('web.approve_off')} />
                {data.sellers.length > 0 && <ul className='rese-list'>
                    {data.sellers.map((one) => (
                        <li key={one.id} className='rese-row'>
                            <span className='rese-tight'>
                                <span className='rese-state'>
                                    <Dot tone={one.state === 'ready' ? 'good' : one.state === 'lost' ? 'bad' : 'wait'} />
                                    <bdi>{one.domain}</bdi>
                                </span>
                                <Quiet>{one.name}</Quiet>
                                {one.problem && one.problem !== 'approval' && <Quiet>{t(`address.why.${one.problem}`)}</Quiet>}
                                {data.options.approve && <Switch checked={one.approved} disabled={busy} onChange={(yes: boolean) => put(`sellers/${one.id}/domain`, { name: one.domain, yes })} label={t('web.allow', { domain: one.domain })} />}
                            </span>
                        </li>
                    ))}
                </ul>}
                <Wrong>{wrong}</Wrong>
            </section>
            <section className='rese-box'>
                <h2>{t('web.console')}</h2>
                <Quiet>{t('web.console_text')}</Quiet>
                {origins.length === 0 ? (
                    <p>{t(data.sellers.length ? 'web.console_good' : 'web.console_none')}</p>
                ) : (
                    <>
                        <p>{[...new Set(origins.flatMap((one) => one.nodes.filter((node) => node.open === false).map((node) => node.name)))].join(', ')}</p>
                        <Copy block text={`allowed_origins:\n${origins.map((one) => `  - https://${one.domain}`).join('\n')}`} />
                    </>
                )}
            </section>
            <section className='rese-box'>
                <h2>{t('web.where')}</h2>
                <Field label={t('web.target')} help={t('web.target_help', { now: data.targets.join(', ') || '-' })}>
                    {(id) => <TextArea id={id} rows={2} dir='ltr' value={now.target} onChange={(event) => setTyped({ ...now, target: event.target.value })} />}
                </Field>
                <Field label={t('web.alias')} help={t('web.alias_help')}>
                    {(id) => <Input id={id} dir='ltr' autoComplete='off' value={now.alias} onChange={(event) => setTyped({ ...now, alias: event.target.value })} />}
                </Field>
                <Field label={t('web.people')}>{(id) => <Input id={id} dir='ltr' inputMode='numeric' value={now.people} onChange={(event) => setTyped({ ...now, people: event.target.value.replace(/\D/g, '') })} />}</Field>
                <Wrong>{wrong}</Wrong>
            </section>
            {dirty && <Save busy={busy} onSave={() => void save()} onUndo={() => setTyped(null)} />}
            <section className='rese-box'>
                <h2>{t('web.shows')}</h2>
                <Quiet>{t('web.shows_text')}</Quiet>
                <ul className='rese-warn'>
                    {['nodes', 'mail', 'dns', 'code'].map((one) => (
                        <li key={one}>{t(`web.show_${one}`)}</li>
                    ))}
                </ul>
            </section>
        </>
    );
}
