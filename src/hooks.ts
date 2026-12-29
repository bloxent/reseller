import { http, toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { why } from './api';

type Method = 'post' | 'put' | 'delete';
/**
 * Sends one change. `done` runs only when the panel has said yes; `error` stays until the next try. Whatever is on the page is asked for again
 * either way, because a refusal often means that somebody else was faster.
 */
export function useSend() {
    const client = useQueryClient();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const send = async <T,>(method: Method, url: string, data?: unknown, said?: string): Promise<T | undefined> => {
        setBusy(true);
        setError('');
        try {
            const answer = await http.request<T>({ method, url, data });
            if (said) toast.success(said);
            return answer.data;
        } catch (problem) {
            setError(why(problem));
            return undefined;
        } finally {
            setBusy(false);
            void client.invalidateQueries({ queryKey: ['rese'] });
            void client.invalidateQueries({ queryKey: ['rese-admin'] });
        }
    };
    return { send, busy, error, clear: () => setError('') };
}
