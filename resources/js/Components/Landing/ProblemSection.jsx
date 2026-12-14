import { Card } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/** What goes wrong today, three ways, then the answer in one line. */
export default function ProblemSection({ copy }) {
    return (
        <section id="problem" className="sp-section" aria-labelledby="problem-title">
            <div className="sp-container">
                <SectionHeading id="problem-title" number="01" kicker={copy.kicker} title={copy.title} />
                <div className="sp-problem-grid">
                    {copy.items.map((item) => (
                        <Card key={item.title} className="sp-card sp-problem-card">
                            <Card.Header>
                                <span className="sp-problem-mark" aria-hidden="true"><Icon name="warning" className="h-5 w-5" /></span>
                                <Card.Title className="sp-card-title">{item.title}</Card.Title>
                            </Card.Header>
                            <Card.Content>
                                <p className="sp-card-text">{item.text}</p>
                            </Card.Content>
                        </Card>
                    ))}
                </div>
                <div className="sp-answer">
                    <span className="sp-answer-kicker">
                        <Icon name="bolt" className="h-4 w-4" />
                        {copy.answerKicker}
                    </span>
                    <p>{copy.answer}</p>
                </div>
            </div>
        </section>
    );
}
