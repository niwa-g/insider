function datePart(value: string): string | null {
    const match = value.match(/^(\d{4}-\d{2}-\d{2})/);
    return match ? match[1] : null;
}

export function toDateInput(value?: string | null): string {
    if (!value) {
        return '';
    }

    return datePart(value) ?? '';
}

export function formatDate(value?: string | null, empty = '—'): string {
    if (!value) {
        return empty;
    }

    const part = datePart(value);
    if (part) {
        const [year, month, day] = part.split('-').map(Number);
        return new Date(year, month - 1, day).toLocaleDateString(undefined, {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString(undefined, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

export function formatDateTime(value?: string | null, empty = '—'): string {
    if (!value) {
        return empty;
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString(undefined, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}
