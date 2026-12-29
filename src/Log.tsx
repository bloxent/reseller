import { Button } from '@pterodactyl/sdk';
import type { LogRow } from './api';
import { Empty, Quiet } from './parts';
import { useWords } from './words';

/** What was done, newest first. */
export function Log({ data, onPage }: { data: { rows: LogRow[]; page: number; pages: number }; onPage?: (page: number) => void }) {
    const { t, moment } = useWords();
    // The names of amounts are kept as short words ("memory: 2 GB > 4 GB") and said in the language of the reader.
    const facts = (row: LogRow) => Object.fromEntries(Object.entries(row.facts).map(([name, value]) => [name, value === '' ? '-' : name === 'what' ? String(value).replace(/(^|, )([a-z]+):/g, (_, before: string, what: string) => `${before}${t(`what.${what}`)}:`) : value]));
    if (!data.rows.length) return <Empty title={t('log.none')} />;
    return (
        <>
            <ul className='rese-list'>
                {data.rows.map((row) => (
                    <li key={row.id} className='rese-row'>
                        <span className='rese-tight'>
                            <span>{t(`log.${row.what}`, facts(row))}</span>
                            <Quiet>
                                {moment(row.at)}
                                {t('comma')}
                                <bdi>{row.by ?? t(`log.by_${row.side}`)}</bdi>
                            </Quiet>
                        </span>
                    </li>
                ))}
            </ul>
            {data.pages > 1 && onPage && (
                <div className='rese-line'>
                    <Button isSecondary disabled={data.page <= 1} onClick={() => onPage(data.page - 1)}>
                        {t('earlier')}
                    </Button>
                    <Quiet>{t('page', { page: data.page, pages: data.pages })}</Quiet>
                    <Button isSecondary disabled={data.page >= data.pages} onClick={() => onPage(data.page + 1)}>
                        {t('further')}
                    </Button>
                </div>
            )}
        </>
    );
}
