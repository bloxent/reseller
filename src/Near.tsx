import { useCurrentUser } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { helpQuery, roleQuery } from './api';
import { Dot, Go, Quiet } from './parts';
import { useWords } from './words';

/** Above the servers of a customer: which of them are paused, and why. */
export function News() {
    const { t, dir, silent } = useWords();
    const user = useCurrentUser();
    const role = useQuery({ ...roleQuery, enabled: !!user }).data?.role;
    const { data } = useQuery({ ...helpQuery, enabled: role === 'customer' });
    if (silent || !data?.paused.length) return null;
    return (
        <div dir={dir} className='rese-near'>
            <div className='rese-box'>
                {data.paused.map((one) => (
                    <div key={one.id} className='rese-line'>
                        <div className='rese-tight'>
                            <p className='rese-state'>
                                <Dot tone='bad' />
                                <span>{t('help.is_paused', { server: one.name })}</span>
                            </p>
                            {one.reason && <Quiet>{one.reason}</Quiet>}
                        </div>
                    </div>
                ))}
                <Go isSecondary destination={{ extension: 'reseller', screen: 'help' }}>
                    {t('help.ask')}
                </Go>
            </div>
        </div>
    );
}
