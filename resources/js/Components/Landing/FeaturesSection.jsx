import { Card } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/** The seven things the platform does, each a card with its icon. */
export default function FeaturesSection({ copy }) {
    return (
        <section id="features" className="sp-section sp-section-tinted" aria-labelledby="features-title">
            <div className="sp-container">
                <SectionHeading id="features-title" number="02" kicker={copy.kicker} title={copy.title} />
                <ul className="sp-feature-grid">
                    {copy.items.map((feature) => (
                        <li key={feature.title}>
                            <Card className="sp-card sp-feature-card">
                                <Card.Header>
                                    <span className="sp-feature-icon" aria-hidden="true"><Icon name={feature.icon} className="h-6 w-6" /></span>
                                    <Card.Title className="sp-card-title">{feature.title}</Card.Title>
                                </Card.Header>
                                <Card.Content>
                                    <p className="sp-card-text">{feature.text}</p>
                                </Card.Content>
                            </Card>
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
