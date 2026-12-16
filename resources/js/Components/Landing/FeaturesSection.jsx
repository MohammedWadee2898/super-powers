import { Card, Chip, ProgressBar, Switch } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/** Twelve months of sample collection for the reports tile. */
const MONTHS = [38, 44, 41, 52, 49, 58, 55, 63, 60, 71, 68, 84];

/** One bento tile: a drawn glimpse of the feature (out of the tab order), then its name and what it does. */
function Tile({ icon, title, text, span, children }) {
    return (
        <li className="sp-tile-cell sp-reveal" data-span={span}>
            <Card className="sp-panel sp-tile">
                <div className="sp-tile-visual" aria-hidden="true" inert>{children}</div>
                <div className="sp-tile-copy">
                    <h3 className="sp-tile-title">
                        <span className="sp-tile-icon" aria-hidden="true"><Icon name={icon} className="h-[18px] w-[18px]" /></span>
                        {title}
                    </h3>
                    <p className="sp-tile-text">{text}</p>
                </div>
            </Card>
        </li>
    );
}

/**
 * What the platform does, as a bento of tiles of two widths, each showing
 * the feature at work in HeroUI's own parts: a reader's route, a receipt,
 * a closed box, a month's chart, the phone offline, the permissions and the
 * company's own name on its receipts.
 */
export default function FeaturesSection({ copy }) {
    const { readings, collection, boxes, reports, app, permissions, brand } = copy;

    return (
        <section id="features" className="sp-section sp-section-tinted" aria-labelledby="features-title">
            <div className="sp-container">
                <SectionHeading id="features-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} />

                <ul className="sp-bento">
                    <Tile icon="gauge" title={readings.title} text={readings.text} span="2">
                        <div className="sp-glimpse sp-route">
                            <div className="sp-route-head">
                                <span>{readings.route}</span>
                                <bdi className="sp-route-count">{readings.progress}</bdi>
                            </div>
                            <ProgressBar aria-label={readings.route} value={80} size="sm" className="sp-route-bar">
                                <ProgressBar.Track><ProgressBar.Fill /></ProgressBar.Track>
                            </ProgressBar>
                            <ul className="sp-route-rows">
                                {readings.rows.map((row) => (
                                    <li key={row.box}>
                                        <bdi dir="ltr" className="sp-mono">{row.box}</bdi>
                                        <bdi dir="ltr" className="sp-route-value">{row.value}</bdi>
                                        <Chip size="sm" variant="soft" color={row.tone === 'warn' ? 'warning' : 'success'}>{row.status}</Chip>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </Tile>

                    <Tile icon="receipt" title={collection.title} text={collection.text}>
                        <div className="sp-glimpse sp-receipt">
                            <div className="sp-receipt-head">
                                <span>{collection.receipt}</span>
                                <Chip size="sm" variant="soft" color="success">{collection.method}</Chip>
                            </div>
                            <bdi dir="ltr" className="sp-receipt-amount">{collection.amount}</bdi>
                            <span className="sp-receipt-account">{collection.account}</span>
                            <span className="sp-receipt-cut" />
                            <div className="sp-receipt-foot"><span>{collection.balance}</span><bdi dir="ltr">{collection.balanceValue}</bdi></div>
                        </div>
                    </Tile>

                    <Tile icon="wallet" title={boxes.title} text={boxes.text}>
                        <div className="sp-glimpse sp-box">
                            <span className="sp-box-seal"><Icon name="check" className="h-5 w-5" /></span>
                            <strong>{boxes.status}</strong>
                            <dl>
                                <div><dt>{boxes.total}</dt><dd><bdi dir="ltr">{boxes.totalValue}</bdi></dd></div>
                                <div><dt>{boxes.diff}</dt><dd className="sp-box-zero"><bdi dir="ltr">{boxes.diffValue}</bdi></dd></div>
                            </dl>
                        </div>
                    </Tile>

                    <Tile icon="chart" title={reports.title} text={reports.text} span="2">
                        <div className="sp-glimpse sp-report">
                            <div className="sp-report-head">
                                <span>{reports.chart}</span>
                                <span className="sp-report-keys">
                                    <Chip size="sm" variant="soft" color="success"><Icon name="excel" className="h-3.5 w-3.5" />{reports.excel}</Chip>
                                    <Chip size="sm" variant="soft">{reports.print}</Chip>
                                </span>
                            </div>
                            <div className="sp-report-bars" dir="ltr">
                                {MONTHS.map((value, index) => (
                                    <span key={index} style={{ '--h': `${value}%` }} data-current={index === MONTHS.length - 1 || undefined} />
                                ))}
                            </div>
                        </div>
                    </Tile>

                    <Tile icon="phone" title={app.title} text={app.text}>
                        <div className="sp-glimpse sp-offline">
                            <span className="sp-offline-wave"><Icon name="power" className="h-5 w-5" /></span>
                            <div>
                                <strong>{app.offline}</strong>
                                <span>{app.sync}</span>
                            </div>
                            <span className="sp-offline-dots"><i /><i /><i /></span>
                        </div>
                    </Tile>

                    <Tile icon="shield" title={permissions.title} text={permissions.text}>
                        <ul className="sp-glimpse sp-perms">
                            {permissions.rows.map((row) => (
                                <li key={row.permission}>
                                    <span><strong>{row.role}</strong>{row.permission}</span>
                                    <Switch isSelected={row.on} aria-label={`${row.role}: ${row.permission}`} size="sm" className="sp-perm-switch">
                                        <Switch.Control><Switch.Thumb /></Switch.Control>
                                    </Switch>
                                </li>
                            ))}
                        </ul>
                    </Tile>

                    <Tile icon="swatch" title={brand.title} text={brand.text}>
                        <div className="sp-glimpse sp-own">
                            <span className="sp-own-logo"><Icon name="building" className="h-6 w-6" /></span>
                            <strong>{brand.company}</strong>
                            <Chip size="sm" variant="soft" color="accent" className="sp-own-badge">{brand.badge}</Chip>
                        </div>
                    </Tile>
                </ul>
            </div>
        </section>
    );
}
