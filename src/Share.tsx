import type { ReactNode } from 'react';
import { AMOUNTS, PARTS, THREE, type Share, type Size, type What } from './api';
import { Heard, Much } from './parts';
import { useWords } from './words';

function Bar({ name, taken, wish, limit, children }: { name: string; taken: number; wish: number; limit: number | null; children: ReactNode }) {
    const whole = limit === null ? 0 : Math.max(limit, taken + wish, 1);
    return (
        <div className='rese-bar' data-over={(limit !== null && taken + wish > limit) || undefined}>
            <div className='rese-bar-text'>
                <span>{name}</span>
                <span className='rese-bar-much'>{children}</span>
            </div>
            {limit !== null && (
                <div className='rese-bar-line' role='meter' aria-label={name} aria-valuemin={0} aria-valuemax={limit} aria-valuenow={Math.min(limit, taken + wish)}>
                    <span style={{ width: `${(taken / whole) * 100}%` }} />
                    {wish > 0 && <span data-wish style={{ width: `${(wish / whole) * 100}%` }} />}
                </div>
            )}
        </div>
    );
}

/** The whole share, with what a wish would take from it. */
export function Bars({ share, wish, few }: { share: Share; wish?: Partial<Record<What, number>>; few?: boolean }) {
    const { t, much } = useWords();
    return (
        <div className='rese-bars'>
            {AMOUNTS.filter((what) => !few || share.limits[what] !== null || (wish?.[what] ?? 0) > 0).map((what) => {
                const [limit, taken, more] = [share.limits[what], share.taken[what], wish?.[what] ?? 0];
                return (
                    <Bar key={what} name={t(`what.${what}`)} taken={taken} wish={more} limit={limit}>
                        {limit === null ? t('bar.endless', { much: much(what, taken + more) }) : taken + more > limit ? t('bar.over', { much: much(what, taken + more - limit) }) : t('bar.taken', { much: much(what, taken + more), limit: much(what, limit) })}
                    </Bar>
                );
            })}
        </div>
    );
}

/** The fields of a size. `null` where something is typed that is no amount. */
export type Typed = Record<keyof Size, number | null>;
export const whole = (size: Typed): size is Size => PARTS.every((what) => size[what] !== null && Number.isInteger(size[what]));
export function SizeFields({ size, onChange }: { size: Typed; onChange: (size: Typed) => void }) {
    const { t } = useWords();
    return (
        <div className='rese-fields rese-sizes'>
            {PARTS.map((what) => (
                <div key={what} className='rese-field'>
                    <span aria-hidden className='rese-label'>
                        {t(`what.${what}`)}
                    </span>
                    <Heard label={t(`what.${what}`)}>{(id) => <Much id={id} what={(THREE as readonly string[]).includes(what) ? (what as 'memory') : 'count'} value={size[what]} onChange={(value) => onChange({ ...size, [what]: value })} />}</Heard>
                </div>
            ))}
        </div>
    );
}
