import { Chip } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import AppLinks from './AppLinks';
import SectionHeading from './SectionHeading';

/**
 * The field app: what it does in the street, its ways in for this device
 * (AppLinks), and the phone drawn beside them, offline and still working.
 */
export default function AppSection({ copy, appLabels, appDownloadUrl }) {
    const { phone } = copy;

    return (
        <section id="app" className="sp-section sp-section-tinted" aria-labelledby="app-title">
            <div className="sp-container sp-app-row">
                <div className="sp-app-copy">
                    <SectionHeading id="app-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} />
                    <ul className="sp-checks sp-reveal">
                        {copy.points.map((point) => (
                            <li key={point}>
                                <span className="sp-check" aria-hidden="true"><Icon name="check" className="h-4 w-4" /></span>
                                {point}
                            </li>
                        ))}
                    </ul>
                    <div className="sp-app-links sp-reveal">
                        <AppLinks
                            labels={appLabels}
                            downloadUrl={appDownloadUrl}
                            primaryClassName="button button--lg button--primary sp-key-lg"
                            secondaryClassName="button button--lg button--secondary sp-key-lg sp-key-soft"
                            hintClassName="sp-app-hint"
                        />
                    </div>
                </div>

                <div className="sp-phone-stage" aria-hidden="true" inert>
                    <div className="sp-phone">
                        <div className="sp-phone-screen">
                            <div className="sp-phone-notch" />
                            <div className="sp-phone-head">
                                <strong>{phone.title}</strong>
                                <Chip size="sm" variant="soft" color="warning" className="sp-phone-offline">{phone.offline}</Chip>
                            </div>
                            <div className="sp-phone-search"><Icon name="search" className="h-4 w-4" />{phone.search}</div>
                            <div className="sp-phone-box">
                                <span>{phone.box}</span>
                                <bdi dir="ltr">{phone.boxValue}</bdi>
                                <span>{phone.count}</span>
                            </div>
                            <ul className="sp-phone-rows">
                                {phone.rows.map((row) => (
                                    <li key={row.account}>
                                        <span className="sp-phone-avatar"><Icon name="user" className="h-4 w-4" /></span>
                                        <span className="sp-phone-who"><bdi dir="ltr">{row.account}</bdi><small>{row.method}</small></span>
                                        <bdi dir="ltr" className="sp-phone-amount">{row.amount}</bdi>
                                    </li>
                                ))}
                            </ul>
                            <span className="sp-phone-action">{phone.action}</span>
                        </div>
                    </div>
                    <span className="sp-phone-halo" />
                </div>
            </div>
        </section>
    );
}
