/**
 * An amount as somebody types it. `big`: gigabytes, kept in megabytes. Nothing typed is null, which is no limit where a limit may be missing.
 * What is no number is NaN and never null: "8 GB" must not become a share without a limit.
 */
export function typed(text: string, big: boolean): number | null {
    // Eastern Arabic figures come from an Arabic keyboard.
    const plain = text.trim().replace(/[٠-٩]/g, (one) => String(one.charCodeAt(0) - 0x660)).replace(/[٫,]/, '.');
    if (plain === '') return null;
    return /^\d{1,9}(\.\d*)?$/.test(plain) ? Math.round(Number(plain) * (big ? 1024 : 1)) : NaN;
}
