import { Card } from '@heroui/react';
import SectionHeading from './SectionHeading';

/** From request to first collection: four numbered steps joined by one line. */
export default function HowSection({ copy }) {
    return (
        <section id="how" className="sp-section" aria-labelledby="how-title">
            <div className="sp-container">
                <SectionHeading id="how-title" kicker={copy.kicker} title={copy.title} align="center" />
                <ol className="sp-steps">
                    {copy.steps.map((step, index) => (
                        <li key={step.title} className="sp-reveal">
                            <span className="sp-step-node" aria-hidden="true"><bdi dir="ltr">{String(index + 1).padStart(2, '0')}</bdi></span>
                            <Card className="sp-panel sp-step">
                                <h3 className="sp-step-title">{step.title}</h3>
                                <p className="sp-step-text">{step.text}</p>
                            </Card>
                        </li>
                    ))}
                </ol>
            </div>
        </section>
    );
}
