import { Card, Chip } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/**
 * Why change: the day as it runs on paper beside the same day in Super
 * Powers, each pain answered on the same line.
 */
export default function ProblemSection({ copy }) {
    return (
        <section id="problem" className="sp-section" aria-labelledby="problem-title">
            <div className="sp-container">
                <SectionHeading id="problem-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} />

                <div className="sp-compare sp-reveal">
                    <Card className="sp-panel sp-compare-side" data-side="before">
                        <Chip size="sm" variant="soft" color="danger" className="sp-compare-tag">{copy.before}</Chip>
                        <ul>
                            {copy.items.map(({ before }) => (
                                <li key={before.title}>
                                    <span className="sp-compare-icon" aria-hidden="true"><Icon name="close" className="h-4 w-4" /></span>
                                    <span><strong>{before.title}</strong>{before.text}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card className="sp-panel sp-compare-side" data-side="after">
                        <Chip size="sm" variant="soft" color="success" className="sp-compare-tag">{copy.after}</Chip>
                        <ul>
                            {copy.items.map(({ after }) => (
                                <li key={after.title}>
                                    <span className="sp-compare-icon" aria-hidden="true"><Icon name="check" className="h-4 w-4" /></span>
                                    <span><strong>{after.title}</strong>{after.text}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>
        </section>
    );
}
