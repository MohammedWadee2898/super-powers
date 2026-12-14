import { Accordion } from '@heroui/react';
import SectionHeading from './SectionHeading';

/** Common questions as HeroUI's Accordion, the first one open. */
export default function FaqSection({ copy }) {
    return (
        <section id="faq" className="sp-section" aria-labelledby="faq-title">
            <div className="sp-container sp-faq-row">
                <SectionHeading id="faq-title" number="05" kicker={copy.kicker} title={copy.title} />
                <Accordion className="sp-faq" defaultExpandedKeys={['0']}>
                    {copy.items.map((item, index) => (
                        <Accordion.Item key={item.q} id={String(index)} className="sp-faq-item">
                            <Accordion.Heading>
                                <Accordion.Trigger className="sp-faq-trigger">
                                    {item.q}
                                    <Accordion.Indicator className="sp-faq-indicator" />
                                </Accordion.Trigger>
                            </Accordion.Heading>
                            <Accordion.Panel>
                                <Accordion.Body className="sp-faq-answer">{item.a}</Accordion.Body>
                            </Accordion.Panel>
                        </Accordion.Item>
                    ))}
                </Accordion>
            </div>
        </section>
    );
}
