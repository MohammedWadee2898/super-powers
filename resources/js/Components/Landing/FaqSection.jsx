import { Accordion, buttonVariants, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/** Common questions as HeroUI's Accordion, the first one open, beside a way to ask directly. */
export default function FaqSection({ copy }) {
    return (
        <section id="faq" className="sp-section sp-section-tinted" aria-labelledby="faq-title">
            <div className="sp-container sp-faq-row">
                <div className="sp-faq-intro">
                    <SectionHeading id="faq-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} />
                    <Link href="#contact" className={`${buttonVariants({ variant: 'secondary', size: 'lg' })} sp-key-lg sp-key-soft sp-reveal`}>
                        <Icon name="chat" className="h-4 w-4" />
                        {copy.ask}
                    </Link>
                </div>
                <Accordion className="sp-faq sp-reveal" defaultExpandedKeys={['0']}>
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
