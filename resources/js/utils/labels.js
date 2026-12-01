export const AVAILABILITY = {
    in_stock: { label: 'In stock', tone: 'saving', icon: 'bi-check-circle' },
    low_stock: { label: 'Low stock', tone: 'warning', icon: 'bi-exclamation-circle' },
    out_of_stock: { label: 'Out of stock', tone: 'danger', icon: 'bi-x-circle' },
    preorder: { label: 'Pre-order', tone: 'info', icon: 'bi-clock' },
    backorder: { label: 'Backorder', tone: 'info', icon: 'bi-clock-history' },
    unknown: { label: 'Unknown', tone: '', icon: 'bi-question-circle' },
};

export const VERIFICATION = {
    verified: { label: 'Verified', tone: 'saving', icon: 'bi-patch-check' },
    reported: { label: 'Reported', tone: 'warning', icon: 'bi-flag' },
    unverified: { label: 'Unverified', tone: '', icon: 'bi-question-diamond' },
    expired: { label: 'Expired', tone: 'danger', icon: 'bi-hourglass-bottom' },
    unavailable: { label: 'Unavailable', tone: 'danger', icon: 'bi-slash-circle' },
};

export const DEAL = {
    excellent_deal: { label: 'Excellent deal', tone: 'accent', icon: 'bi-stars' },
    good_deal: { label: 'Good deal', tone: 'saving', icon: 'bi-hand-thumbs-up' },
    typical_price: { label: 'Typical price', tone: '', icon: 'bi-dash-circle' },
    above_average: { label: 'Above recent average', tone: 'danger', icon: 'bi-arrow-up-right' },
    target_reached: { label: 'Target price reached', tone: 'accent', icon: 'bi-bullseye' },
    lowest_recorded: { label: 'Lowest recorded price', tone: 'accent', icon: 'bi-graph-down-arrow' },
    insufficient_history: { label: 'Insufficient pricing history', tone: '', icon: 'bi-hourglass-split' },
};

export const RECOMMENDATION = {
    buy_now: { label: 'Buy now', tone: 'accent', icon: 'bi-bag-check' },
    consider_purchasing: { label: 'Consider purchasing', tone: 'saving', icon: 'bi-hand-index' },
    wait: { label: 'Wait for a better price', tone: 'warning', icon: 'bi-hourglass' },
    target_reached: { label: 'Target price reached', tone: 'accent', icon: 'bi-bullseye' },
    monitor_upcoming_sales: { label: 'Monitor upcoming sales', tone: 'info', icon: 'bi-calendar-event' },
    insufficient_data: { label: 'Insufficient data', tone: '', icon: 'bi-hourglass-split' },
};

export const FREQUENCIES = {
    hourly: 'Every hour',
    every_6_hours: 'Every 6 hours',
    every_12_hours: 'Every 12 hours',
    daily: 'Daily',
    weekly: 'Weekly',
    manual: 'Manual refresh only',
};

export const OFFER_TAGS = {
    clearance: 'Clearance',
    flash_sale: 'Flash sale',
    seasonal_sale: 'Seasonal sale',
    loyalty: 'Loyalty discount',
    first_time: 'First-time customer',
    membership: 'Membership exclusive',
    bundle: 'Bundle offer',
    free_gift: 'Free gift with purchase',
};

export const CHANNELS = {
    online: 'Online only',
    in_store: 'In-store only',
    both: 'Online and in-store',
    pickup: 'Local pickup',
    same_day: 'Same-day delivery',
    standard: 'Standard delivery',
    international: 'International shipping',
};

export const CONDITIONS = { new: 'New', refurbished: 'Refurbished', used: 'Secondhand / used' };
