const dateFormatter = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
const moneyFormatter = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

export function moneyLabel(cents) {
    return moneyFormatter.format(cents / 100);
}

export function dateLabel(value) {
    return value ? dateFormatter.format(new Date(value)) : '—';
}

export function timestampLabel(value, timeZone) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone })
        .format(new Date(value.includes(' ') ? value.replace(' ', 'T') + 'Z' : value));
}

export function loanStatus(record, today) {
    return record.return_status || (isOverdue(record, today) ? 'overdue' : record.status);
}

export function isOverdue(record, today) {
    return record.status === 'borrowed' && Boolean(record.due_date) && record.due_date < today;
}

export function returnRequestAction(record, today) {
    return {
        title: record.due_date && today < record.due_date
            ? 'Are you sure you want to return this book early?'
            : 'Are you sure you want to return this book?',
        description: `Bring “${record.book.title}” to the library desk. Staff will complete your return when they receive the book.`,
        label: 'Confirm Return',
        url: `/user/borrowings/${record.id}/request-return`,
    };
}

export function cancelReservationAction(book) {
    return {
        title: 'Cancel this reservation?',
        description: `Cancel your reservation for “${book.title}”? You’ll lose your place in line or release your pickup copy.`,
        label: 'Cancel reservation',
        url: `/user/books/${book.id}/hold`,
        method: 'delete',
        danger: true,
    };
}

export const sortByDate = [['newest', 'Newest first'], ['oldest', 'Oldest first']];
export const accountStatuses = [['', 'All statuses'], ['active', 'Active'], ['inactive', 'Inactive']];
