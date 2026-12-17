import { useEffect } from 'react';

/**
 * Gives every cell of every `.data-table` a `data-label` with its column's
 * title, so on a narrow screen (see app.css) each row can show as a card
 * with the title above each value. The row buttons' column (ActionsTh)
 * gets none. Re-runs whenever the page's rows change, at most once a
 * frame however many changes come in at once.
 *
 * A table that scrolls inside its container (a wide table on a phone) makes
 * the container a labelled region the keyboard can reach and scroll
 * (tabindex 0), as WCAG asks of a scrollable region.
 */
export function useResponsiveTables() {
    useEffect(() => {
        let frame = null;

        function reachScrollingRegions() {
            document.querySelectorAll('.data-table-container, .gl-st-scroll').forEach((region) => {
                const scrolls = region.scrollWidth > region.clientWidth + 1 || region.scrollHeight > region.clientHeight + 1;

                if (scrolls && !region.hasAttribute('tabindex')) {
                    region.setAttribute('tabindex', '0');
                    region.setAttribute('role', 'region');
                    region.setAttribute('aria-label', region.querySelector('table')?.getAttribute('aria-label') ?? 'جدول قابل للتمرير');
                    region.dataset.reachable = '';
                } else if (!scrolls && 'reachable' in region.dataset) {
                    region.removeAttribute('tabindex');
                    region.removeAttribute('role');
                    region.removeAttribute('aria-label');
                    delete region.dataset.reachable;
                }
            });
        }

        function label() {
            frame = null;
            reachScrollingRegions();

            document.querySelectorAll('table.data-table').forEach((table) => {
                const titles = [...table.querySelectorAll('thead th')].map((th) => (th.hasAttribute('data-actions') ? '' : th.textContent.trim()));

                table.querySelectorAll('tbody tr').forEach((row) => {
                    [...row.children].forEach((cell, index) => {
                        const title = titles[index] ?? '';

                        if (cell.dataset.label !== title) {
                            cell.dataset.label = title;
                        }
                    });
                });
            });
        }

        function schedule() {
            frame ??= requestAnimationFrame(label);
        }

        label();
        const observer = new MutationObserver(schedule);
        observer.observe(document.body, { childList: true, subtree: true });

        return () => {
            observer.disconnect();

            if (frame !== null) {
                cancelAnimationFrame(frame);
            }
        };
    }, []);
}
