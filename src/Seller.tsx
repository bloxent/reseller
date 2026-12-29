import { PageContentBlock, PageHeading, Spinner, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { frontQuery, get, MINE, type LogRow } from './api';
import { Log } from './Log';
import { Dot, Pending, Quiet, Tabs } from './parts';
import Look from './seller/Look';
import Overview from './seller/Overview';
import People from './seller/People';
import Plans from './seller/Plans';
import Servers from './seller/Servers';
import Write from './seller/Write';
import { useWords } from './words';

const tabs = ['overview', 'people', 'servers', 'plans', 'look', 'write', 'log'] as const;
export type SellerTab = (typeof tabs)[number];

function Diary() {
    const [page, setPage] = useState(1);
    const { data, error, refetch } = useQuery({ queryKey: ['rese', 'log', page], queryFn: () => get<{ rows: LogRow[]; page: number; pages: number }>(`${MINE}/log`, { page }) });
    return data ? <Log data={data} onPage={setPage} /> : <Pending error={error} again={() => void refetch()} />;
}

/** The page of a seller. */
export default function Seller() {
    const { t, dir, silent } = useWords();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'overview';
    const [dirty, setDirty] = useState(false);
    // Whatever is on its way is looked at every few seconds, all else when somebody comes back to the page.
    const { data, error, refetch } = useQuery({ ...frontQuery, refetchInterval: ({ state }) => (state.data?.servers.some((one) => one.step === 'making' || one.step === 'installing') ? 4000 : false) });
    useNavigationBlocker(dirty, { message: t('leave') });
    // Whoever leaves with changes was asked by the panel.
    useEffect(() => setDirty(false), [tab]);
    const open = (next: SellerTab, more: Record<string, string | number> = {}) => void go({ extension: 'reseller', screen: 'seller', search: { ...(next === 'overview' ? {} : { tab: next }), ...more } });
    if (silent) {
        return (
            <PageContentBlock title=''>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('seller.title')}>
            <div dir={dir} className='rese-page'>
                <PageHeading title={t('seller.title')} />
                <Tabs label={t('seller.title')} now={tab} onChange={(next) => next !== tab && open(next)} all={tabs.map((id) => ({ id, name: t(`seller.${id}`), ...(id === 'people' ? { count: data && data.people.length + data.invited.length } : id === 'servers' ? { count: data?.servers.length } : {}) }))} />
                <div role='tabpanel' id='rese-panel' aria-labelledby={`rese-tab-${tab}`} className='rese-stack'>
                    {!data ? (
                        <Pending error={error} again={() => void refetch()} />
                    ) : (
                        <>
                            {data.state !== 'open' && (
                                <div className='rese-box'>
                                    <p className='rese-state'>
                                        <Dot tone='bad' />
                                        <span className='rese-strong'>{t(`state.${data.state}`)}</span>
                                    </p>
                                    <Quiet>{t(`state.${data.state}_text`)}</Quiet>
                                    {data.reason && <p>{data.reason}</p>}
                                </div>
                            )}
                            {tab === 'overview' && <Overview front={data} open={open} />}
                            {tab === 'people' && <People front={data} open={open} />}
                            {tab === 'servers' && <Servers front={data} person={Number(search?.person) || null} make={search?.make !== undefined} open={open} />}
                            {tab === 'plans' && <Plans front={data} />}
                            {tab === 'look' && <Look front={data} setDirty={setDirty} />}
                            {tab === 'write' && <Write front={data} />}
                            {tab === 'log' && <Diary />}
                        </>
                    )}
                </div>
            </div>
        </PageContentBlock>
    );
}
