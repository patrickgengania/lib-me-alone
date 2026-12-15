const dateFormatter = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });

export function dateLabel(value) {
    return value ? dateFormatter.format(new Date(value)) : '—';
}

export function loanStatus(record, today) {
    return record.status === 'borrowed' && record.due_date && record.due_date < today ? 'overdue' : record.status;
}

export const sortByDate = [['newest', 'Newest first'], ['oldest', 'Oldest first']];
export const accountStatuses = [['', 'All statuses'], ['active', 'Active'], ['inactive', 'Inactive']];
