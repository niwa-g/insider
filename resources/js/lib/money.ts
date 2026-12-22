export const ENTRY_CURRENCIES = ['LKR', 'USD'] as const;

export type EntryCurrency = (typeof ENTRY_CURRENCIES)[number];

export function convertToBase(
    amount: number,
    from: string,
    base: string,
    usdLkrRate: number | null | undefined,
): number | null {
    const source = from.toUpperCase();
    const target = base.toUpperCase();

    if (source === target) {
        return roundMoney(amount);
    }

    if (!usdLkrRate || usdLkrRate <= 0) {
        return null;
    }

    if (source === 'USD' && target === 'LKR') {
        return roundMoney(amount * usdLkrRate);
    }

    if (source === 'LKR' && target === 'USD') {
        return roundMoney(amount / usdLkrRate);
    }

    return null;
}

export function convertCurrency(
    amount: number,
    from: string,
    to: string,
    base: string,
    usdLkrRate: number | null | undefined,
): number | null {
    const source = from.toUpperCase();
    const target = to.toUpperCase();

    if (source === target) {
        return roundMoney(amount);
    }

    const inBase = convertToBase(amount, source, base, usdLkrRate);
    if (inBase === null) {
        return null;
    }

    if (target === base.toUpperCase()) {
        return inBase;
    }

    return convertToBase(inBase, base, target, usdLkrRate);
}

export function formatMoney(amount: number | string | null | undefined, currency: string): string {
    return `${currency} ${Number(amount || 0).toFixed(2)}`;
}

export function formatServicePrice(
    amount: number | string | null | undefined,
    currency: string | null | undefined,
    baseAmount: number | string | null | undefined,
    baseCurrency: string,
): string {
    const entered = formatMoney(amount, currency || baseCurrency);
    if (!currency || currency === baseCurrency) {
        return entered;
    }

    return `${entered} · ${formatMoney(baseAmount, baseCurrency)}`;
}

function roundMoney(value: number): number {
    return Math.round(value * 100) / 100;
}
