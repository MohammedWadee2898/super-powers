import { Chip, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';

/**
 * The opening band, dark navy in either theme: the promise, the two ways
 * on (request, plans), and the dashboard in a frame with the live events
 * that run through it.
 */
export default function Hero({ copy }) {
    const [first, second, third] = copy.title;

    return (
        <section className="sp-hero" aria-labelledby="sp-hero-title">
            <div className="sp-hero-grid" aria-hidden="true" />
            <div className="sp-container sp-hero-row">
                <div className="sp-hero-text">
                    <Chip className="sp-hero-eyebrow">
                        <Icon name="bolt" className="h-4 w-4" />
                        {copy.eyebrow}
                    </Chip>
                    <h1 id="sp-hero-title" className="sp-hero-title">
                        <span>{first}</span>
                        <span className="sp-hero-accent">{second}</span>
                        <span>{third}</span>
                    </h1>
                    <p className="sp-hero-lead">{copy.lead}</p>
                    <div className="sp-hero-actions">
                        <Link href="#contact" className="sp-btn sp-btn-amber">{copy.primary}</Link>
                        <Link href="#pricing" className="sp-btn sp-btn-ghost-light">{copy.secondary}</Link>
                    </div>
                    <ul className="sp-hero-proof">
                        {copy.proof.map((item) => (
                            <li key={item}>
                                <Icon name="check" className="h-4 w-4" />
                                {item}
                            </li>
                        ))}
                    </ul>
                </div>

                <div className="sp-hero-visual">
                    <figure className="sp-hero-screen">
                        <img src="/images/platform/screens/dashboard.webp" alt={copy.screenAlt} width="1440" height="900" fetchPriority="high" />
                    </figure>
                    {copy.pulse.map((event, index) => (
                        <div key={event.label} className="sp-hero-pulse" data-position={index} aria-hidden="true">
                            <span className="sp-hero-pulse-dot" />
                            <span className="sp-hero-pulse-label">{event.label}</span>
                            <bdi dir="ltr" className="sp-hero-pulse-value">{event.value}</bdi>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}
