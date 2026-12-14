/**
 * The wa.me link that opens a chat with the platform's number, prefilled
 * with what the visitor typed in the request form, or null when no number
 * is set (the key is then hidden).
 */
export function whatsappLink(number, form, { intro, fields }, planName) {
    const digits = String(number ?? '').replace(/\D+/g, '');

    if (!digits) {
        return null;
    }

    const lines = [
        intro,
        [fields.company, form.company_name],
        [fields.contact, form.contact_name],
        [fields.phone, form.phone],
        [fields.subscribers, form.subscriber_count],
        [fields.plan, planName],
        [fields.note, form.note],
    ]
        .filter((line) => typeof line === 'string' || String(line[1] ?? '').trim() !== '')
        .map((line) => (typeof line === 'string' ? line : `${line[0]}: ${String(line[1]).trim()}`));

    return `https://wa.me/${digits}?text=${encodeURIComponent(lines.join('\n'))}`;
}
