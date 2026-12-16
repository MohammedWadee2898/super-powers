/**
 * The Super Powers mark and name for the landing page, drawn inline so it
 * takes the page's colours in either theme: the bolt on a deep tile, and the
 * Arabic name over the Latin one.
 */
export default function LandingLogo({ platform, className = '' }) {
    return (
        <span className={`sp-brand ${className}`}>
            <svg className="sp-brand-mark" viewBox="0 0 48 48" aria-hidden="true">
                <rect width="48" height="48" rx="14" className="sp-brand-tile" />
                <path className="sp-brand-bolt" d="M27.5 6 12 27h10.5L19 42l17-22H25.2z" />
            </svg>
            <span className="sp-brand-text">
                <span className="sp-brand-name">{platform.name}</span>
                <span className="sp-brand-latin" dir="ltr">{platform.nameEnglish}</span>
            </span>
        </span>
    );
}
