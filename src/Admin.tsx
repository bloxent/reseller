import { PageContentBlock, PageHeading, Spinner, useNavigationBlocker, usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import Addresses from './admin/Addresses';
import Extensions from './admin/Extensions';
import Sellers from './admin/Sellers';
import { overviewQuery } from './api';
import { Pending, Tabs } from './parts';
import { useWords } from './words';

const tabs = ['sellers', 'addresses', 'extensions'] as const;

/** The page of the administrators. */
export default function Admin() {
    const { t, dir, silent } = useWords();
    const search = usePanelLocation().search as Record<string, unknown> | undefined;
    const go = usePanelNavigate();
    const tab = tabs.find((one) => one === search?.tab) ?? 'sellers';
    const [dirty, setDirty] = useState(false);
    const { data, error, refetch } = useQuery(overviewQuery);
    useNavigationBlocker(dirty, { message: t('leave') });
    useEffect(() => setDirty(false), [tab]);
    if (silent) {
        return (
            <PageContentBlock title='Reseller'>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='rese-page'>
                <PageHeading title={t('title')} description={t('admin.about')} />
                <Tabs label={t('title')} now={tab} onChange={(next) => next !== tab && void go({ extension: 'reseller', screen: 'admin', search: next === 'sellers' ? {} : { tab: next } })} all={tabs.map((id) => ({ id, name: t(`admin.${id}`), ...(id === 'sellers' ? { count: data?.counts.sellers } : id === 'addresses' ? { count: data?.counts.addresses } : {}) }))} />
                <div role='tabpanel' id='rese-panel' aria-labelledby={`rese-tab-${tab}`} className='rese-stack'>
                    {!data ? <Pending error={error} again={() => void refetch()} /> : tab === 'sellers' ? <Sellers all={data} /> : tab === 'addresses' ? <Addresses setDirty={setDirty} /> : <Extensions setDirty={setDirty} />}
                </div>
            </div>
        </PageContentBlock>
    );
}
