import { PageContentBlock, PageHeading, Spinner } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { helpQuery } from './api';
import { Dot, Empty, Pending, Quiet } from './parts';
import { useWords } from './words';

/** The page of a customer: whom to ask, what is paused, and what was written to them. */
export default function Help() {
    const { t, dir, silent, moment } = useWords();
    const { data, error, refetch } = useQuery(helpQuery);
    if (silent) {
        return (
            <PageContentBlock title=''>
                <Spinner size='large' centered />
            </PageContentBlock>
        );
    }
    return (
        <PageContentBlock title={t('help.title')}>
            <div dir={dir} className='rese-page'>
                <PageHeading title={t('help.title')} />
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : (
                    <>
                        <section className='rese-box'>
                            <h2>{data.name}</h2>
                            {data.help && <p className='rese-pre'>{data.help}</p>}
                            {data.support ? (
                                <p>
                                    <a className='rese-link' href={data.support.includes('://') ? data.support : `mailto:${data.support}`} target='_blank' rel='noreferrer'>
                                        <bdi>{data.support}</bdi>
                                    </a>
                                </p>
                            ) : (
                                !data.help && <Quiet>{t('help.nothing')}</Quiet>
                            )}
                        </section>
                        {data.paused.length > 0 && (
                            <section className='rese-box'>
                                <h2>{t('help.paused')}</h2>
                                <ul className='rese-list'>
                                    {data.paused.map((one) => (
                                        <li key={one.id} className='rese-row'>
                                            <span className='rese-tight'>
                                                <span className='rese-state'>
                                                    <Dot tone='bad' />
                                                    <bdi>{one.name}</bdi>
                                                </span>
                                                <Quiet>{one.reason || t('help.no_reason')}</Quiet>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        <h2>{t('help.news')}</h2>
                        {data.messages.length ? (
                            data.messages.map((one) => (
                                <article key={one.id} className='rese-box'>
                                    <h3>{one.title}</h3>
                                    <Quiet>{moment(one.at)}</Quiet>
                                    <p className='rese-pre'>{one.text}</p>
                                </article>
                            ))
                        ) : (
                            <Empty title={t('help.no_news')} />
                        )}
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}
