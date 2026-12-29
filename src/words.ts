import { useExtensionTranslation } from './spoken';

export type Say = (key: string, values?: Record<string, string | number>) => string;
/** The words of resources/lang/<language>/ui.php, from the build. Text for people never stands in the code. */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    const language = locale.slice(0, 2).toLowerCase();
    // The panel itself always reads from left to right, so the page says how its own words run.
    const dir = language === 'ar' ? ('rtl' as const) : undefined;
    // Names and amounts keep their own direction inside an Arabic sentence.
    const t: Say = dir ? (key, values = {}) => say(key, Object.fromEntries(Object.entries(values).map(([name, value]) => [name, typeof value === 'string' ? `\u2068${value}\u2069` : value]))) : say;
    // Figures as they stand in the panel, and the day before the month.
    const how = locale.startsWith('en') ? 'en-GB' : language === 'ar' ? 'ar-u-nu-latn' : locale;
    return {
        t,
        silent: !ready,
        locale,
        dir,
        number: (value: number) => new Intl.NumberFormat(how).format(value),
        day: (at: number) => new Intl.DateTimeFormat(how, { day: 'numeric', month: 'short', year: 'numeric' }).format(at * 1000),
        moment: (at: number) => new Intl.DateTimeFormat(how, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(at * 1000),
        /** An amount of something in its own unit. */
        much: (what: string, value: number): string => {
            if (what === 'cpu') return new Intl.NumberFormat(how, { style: 'percent', maximumFractionDigits: 1 }).format(value / 100);
            if (what !== 'memory' && what !== 'disk') return new Intl.NumberFormat(how).format(value);
            const big = value >= 1024;
            return new Intl.NumberFormat(how, { style: 'unit', unit: big ? 'gigabyte' : 'megabyte', maximumFractionDigits: 1 }).format(big ? value / 1024 : value);
        },
        /** Memory and disk are typed in gigabytes: the word for it beside the field. */
        gigabyte: new Intl.NumberFormat(how, { style: 'unit', unit: 'gigabyte' }).formatToParts(1).find((one) => one.type === 'unit')?.value ?? 'GB',
        names: (all: string[]) => all.join(language === 'ar' ? '، ' : language === 'zh' ? '、' : ', '),
    };
}
