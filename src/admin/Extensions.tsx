import { Switch } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ADMIN, get } from '../api';
import { useSend } from '../hooks';
import { Empty, Pending, Quiet, Save, Wrong } from '../parts';
import { useWords } from '../words';

/** Which other extensions a seller's customers see. */
export default function Extensions({ setDirty }: { setDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['rese-admin', 'extensions'], queryFn: () => get<{ extensions: { id: string; name: string; shown: boolean; usual: boolean }[] }>(`${ADMIN}/extensions`) });
    const { send, busy, error: wrong } = useSend();
    const [typed, setTyped] = useState<Record<string, boolean>>({});
    const changed = Object.fromEntries(Object.entries(typed).filter(([id, on]) => data?.extensions.some((one) => one.id === id && one.shown !== on)));
    const dirty = Object.keys(changed).length > 0;
    useEffect(() => setDirty(dirty), [dirty]);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const save = async () => {
        if (await send('put', `${ADMIN}/options`, { extensions: changed }, t('saved'))) {
            await refetch();
            setTyped({});
        }
    };
    return (
        <>
            <Quiet>{t('others.about')}</Quiet>
            {data.extensions.length === 0 ? (
                <Empty title={t('others.none')} />
            ) : (
                <div className='rese-box'>
                    {data.extensions.map((one) => {
                        const on = typed[one.id] ?? one.shown;
                        return <Switch key={one.id} checked={on} onChange={(next: boolean) => setTyped({ ...typed, [one.id]: next })} label={one.name} description={on && !one.usual ? t('others.careful') : !one.usual ? t('others.speaks') : undefined} />;
                    })}
                </div>
            )}
            <Wrong>{wrong}</Wrong>
            {dirty && <Save busy={busy} onSave={() => void save()} onUndo={() => setTyped({})} />}
        </>
    );
}
