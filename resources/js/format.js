const dateFormatter = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
const moneyFormatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

export function moneyLabel(cents) {
    return moneyFormatter.format(cents / 100);
}

export function dateLabel(value) {
    return value ? dateFormatter.format(new Date(value)) : '—';
}

export function timestampLabel(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' })
        .format(new Date(value.includes(' ') ? value.replace(' ', 'T') + 'Z' : value));
}

export function loanStatus(record, today) {
    return record.status === 'borrowed' && record.due_date && record.due_date < today ? 'overdue' : record.status;
}

export const sortByDate = [['newest', 'Newest first'], ['oldest', 'Oldest first']];
export const accountStatuses = [['', 'All statuses'], ['active', 'Active'], ['inactive', 'Inactive']];
