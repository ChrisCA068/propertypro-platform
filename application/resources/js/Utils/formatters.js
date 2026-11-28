export const resolveMediaUrl = (mediaItem) => {
    if (!mediaItem) return null;
    if (mediaItem.external_url) return mediaItem.external_url;
    if (mediaItem.file_path) return `/storage/${String(mediaItem.file_path).replace(/^\/+/, '')}`;
    return null;
};

export const formatNgn = (amount, maximumFractionDigits = 2) => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        maximumFractionDigits,
    }).format(Number(amount || 0));
};
