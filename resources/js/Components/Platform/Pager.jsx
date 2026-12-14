import { Link } from '@inertiajs/react';

/** The previous and next pages of a Laravel paginator. */
export default function Pager({ page }) {
    if (!page.prev_page_url && !page.next_page_url) {
        return null;
    }

    return (
        <nav className="sp-pager" aria-label="الصفحات">
            {page.prev_page_url ? <Link href={page.prev_page_url} preserveScroll className="font-bold underline">السابقة</Link> : <span />}
            <span className="sp-muted">صفحة <bdi dir="ltr">{page.current_page}</bdi></span>
            {page.next_page_url ? <Link href={page.next_page_url} preserveScroll className="font-bold underline">التالية</Link> : <span />}
        </nav>
    );
}
