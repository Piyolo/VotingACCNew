(function (global) {
    const formatter = new Intl.DateTimeFormat('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });

    function formatDisplayDate(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        let date;
        if (value instanceof Date) {
            date = value;
        } else {
            const parts = String(value).trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,3})?)?)?$/);
            date = parts
                ? new Date(Number(parts[1]), Number(parts[2]) - 1, Number(parts[3]), Number(parts[4] || 0), Number(parts[5] || 0), Number(parts[6] || 0))
                : new Date(value);
        }

        return Number.isNaN(date.getTime()) ? '—' : formatter.format(date);
    }

    global.formatDisplayDate = formatDisplayDate;
})(window);
