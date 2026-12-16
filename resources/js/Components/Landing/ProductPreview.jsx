import { Card, Chip } from '@heroui/react';
import Icon from '@/Components/UI/Icon';

/** Thirty days of sample collection, rising toward today, for the drawn chart. */
const DAYS = [12, 18, 15, 22, 19, 26, 24, 30, 27, 34, 31, 29, 36, 40, 37, 44, 41, 48, 45, 52, 49, 55, 60, 57, 63, 61, 68, 72, 70, 82];

/** The chart's line and the area under it, as SVG paths over a 600 × 180 box. */
function chartPaths(values, width = 600, height = 180) {
    const top = Math.max(...values);
    const points = values.map((value, index) => [(index / (values.length - 1)) * width, height - (value / top) * (height - 16)]);
    const line = points.reduce((path, [x, y], index) => {
        if (index === 0) {
            return `M${x},${y}`;
        }
        const [px, py] = points[index - 1];
        const mid = (px + x) / 2;

        return `${path} C${mid},${py} ${mid},${y} ${x},${y}`;
    }, '');

    return { line, area: `${line} L${width},${height} L0,${height} Z`, last: points[points.length - 1] };
}

const RAIL = ['home', 'users', 'gauge', 'wallet', 'chart', 'cog'];

/**
 * The product, drawn in the page's colours rather than shown as a picture:
 * the dashboard's top bar, its side rail, the day's figures, the month's
 * collection and what waits for follow-up. Read as one picture by assistive
 * technology (its label says what it shows) and out of the tab order.
 */
export default function ProductPreview({ copy }) {
    const { preview, pulse } = copy;
    const { line, area, last } = chartPaths(DAYS);

    return (
        <figure className="sp-preview" aria-label={copy.screenAlt} role="img">
            <div className="sp-preview-frame" aria-hidden="true" inert>
                <div className="sp-preview-bar">
                    <span className="sp-preview-dots"><i /><i /><i /></span>
                    <span className="sp-preview-search"><Icon name="search" className="h-4 w-4" />{preview.search}</span>
                    <span className="sp-preview-bar-end">
                        <Chip size="sm" variant="soft" className="sp-preview-chip">{preview.range}</Chip>
                        <span className="sp-preview-pay"><Icon name="receipt" className="h-4 w-4" />{preview.pay}</span>
                    </span>
                </div>

                <div className="sp-preview-body">
                    <nav className="sp-preview-rail">
                        <svg className="sp-preview-rail-mark" viewBox="0 0 48 48"><rect width="48" height="48" rx="14" className="sp-brand-tile" /><path className="sp-brand-bolt" d="M27.5 6 12 27h10.5L19 42l17-22H25.2z" /></svg>
                        {RAIL.map((name, index) => (
                            <span key={name} className="sp-preview-rail-item" data-active={index === 0 || undefined}><Icon name={name} className="h-[18px] w-[18px]" /></span>
                        ))}
                    </nav>

                    <div className="sp-preview-main">
                        <div className="sp-preview-greeting">
                            <strong>{preview.greeting}</strong>
                            <span>{preview.scope}</span>
                        </div>

                        <div className="sp-preview-kpis">
                            {preview.kpis.map((kpi) => (
                                <Card key={kpi.label} className="sp-preview-card sp-preview-kpi">
                                    <span className="sp-preview-label">{kpi.label}</span>
                                    <span className="sp-preview-figure" data-tone={kpi.tone}>
                                        <bdi dir="ltr">{kpi.value}</bdi>
                                        {kpi.trend && <Chip size="sm" color="success" variant="soft" className="sp-preview-trend"><bdi dir="ltr">{kpi.trend}</bdi></Chip>}
                                    </span>
                                    <span className="sp-preview-note">{kpi.note}</span>
                                </Card>
                            ))}
                        </div>

                        <div className="sp-preview-panels">
                            <Card className="sp-preview-card sp-preview-chart">
                                <span className="sp-preview-label sp-preview-label-strong">{preview.chartTitle}</span>
                                <svg viewBox="0 0 600 180" preserveAspectRatio="none" className="sp-preview-svg">
                                    <defs>
                                        <linearGradient id="sp-area" x1="0" x2="0" y1="0" y2="1">
                                            <stop offset="0%" className="sp-area-top" />
                                            <stop offset="100%" className="sp-area-bottom" />
                                        </linearGradient>
                                    </defs>
                                    {[45, 90, 135].map((y) => <line key={y} x1="0" x2="600" y1={y} y2={y} className="sp-preview-gridline" />)}
                                    <path d={area} fill="url(#sp-area)" />
                                    <path d={line} className="sp-preview-line" />
                                    <circle cx={last[0] - 4} cy={last[1]} r="6" className="sp-preview-point" />
                                </svg>
                            </Card>

                            <Card className="sp-preview-card sp-preview-queue">
                                <span className="sp-preview-label sp-preview-label-strong">{preview.queueTitle}</span>
                                <ul>
                                    {preview.queue.map((item) => (
                                        <li key={item.label}>
                                            <span>{item.label}</span>
                                            <span className="sp-count" data-tone={item.tone}><bdi dir="ltr">{item.value}</bdi></span>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        </div>
                    </div>
                </div>
            </div>

            {pulse.map((event, index) => (
                <div key={event.label} className="sp-pulse" data-position={index} aria-hidden="true">
                    <span className="sp-pulse-icon"><Icon name={index === 0 ? 'gauge' : 'check'} className="h-4 w-4" /></span>
                    <span className="sp-pulse-text">
                        <span className="sp-pulse-label">{event.label}</span>
                        <bdi dir="ltr" className="sp-pulse-value">{event.value}</bdi>
                    </span>
                    <span className="sp-pulse-dot" />
                </div>
            ))}
        </figure>
    );
}
