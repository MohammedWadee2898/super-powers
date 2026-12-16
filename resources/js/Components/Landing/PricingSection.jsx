import { Button, Card, Chip, Separator } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';

/** A plan's price, or «price on request» while the owner has not set one. */
function PlanPrice({ plan, copy }) {
    if (plan.price === null || plan.price === undefined || plan.price === '') {
        return <p className="sp-plan-price sp-plan-price-open">{copy.priceOnRequest}</p>;
    }

    return (
        <p className="sp-plan-price">
            <bdi dir="ltr" className="sp-plan-amount">{plan.price}{plan.currency ? ` ${plan.currency}` : ''}</bdi>
            {plan.period && <span className="sp-plan-period">/ {plan.period}</span>}
        </p>
    );
}

/**
 * The plans the owner shows (three or four, from the `plans` prop), in their
 * order, the featured one lifted and ringed. Each plan's key fills the
 * request form with it. With no plans the section invites a request instead.
 */
export default function PricingSection({ copy, plans, onChoosePlan }) {
    const ordered = [...plans].sort((first, second) => (first.order ?? 0) - (second.order ?? 0));

    return (
        <section id="pricing" className="sp-section" aria-labelledby="pricing-title">
            <div className="sp-container">
                <SectionHeading id="pricing-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} align="center" />

                {ordered.length === 0 ? (
                    <Card className="sp-panel sp-plans-empty">
                        <Card.Header>
                            <Card.Title className="sp-plan-name">{copy.emptyTitle}</Card.Title>
                            <Card.Description className="sp-plan-description">{copy.emptyText}</Card.Description>
                        </Card.Header>
                        <Card.Footer>
                            <Button size="lg" className="sp-key-lg" onPress={() => onChoosePlan('')}>{copy.emptyCta}</Button>
                        </Card.Footer>
                    </Card>
                ) : (
                    <ul className="sp-plans" data-count={ordered.length}>
                        {ordered.map((plan) => (
                            <li key={plan.id} className="sp-reveal">
                                <Card className="sp-panel sp-plan" data-featured={plan.featured ? 'true' : undefined}>
                                    <Card.Header className="sp-plan-head">
                                        <div className="sp-plan-title-row">
                                            <Card.Title className="sp-plan-name">{plan.name}</Card.Title>
                                            {plan.featured && <Chip size="sm" variant="primary" color="accent" className="sp-plan-badge">{copy.featured}</Chip>}
                                        </div>
                                        {plan.description && <Card.Description className="sp-plan-description">{plan.description}</Card.Description>}
                                    </Card.Header>
                                    <Card.Content className="sp-plan-body">
                                        <PlanPrice plan={plan} copy={copy} />
                                        <Button
                                            size="lg"
                                            fullWidth
                                            variant={plan.featured ? 'primary' : 'secondary'}
                                            className={`sp-key-lg ${plan.featured ? '' : 'sp-key-soft'}`}
                                            onPress={() => onChoosePlan(plan.id)}
                                        >
                                            {copy.choose}
                                        </Button>
                                        {(plan.limits?.length > 0 || plan.features?.length > 0) && <Separator className="sp-plan-separator" />}
                                        {plan.limits?.length > 0 && (
                                            <dl className="sp-plan-limits">
                                                {plan.limits.map((limit) => (
                                                    <div key={limit.label}>
                                                        <dt>{limit.label}</dt>
                                                        <dd><bdi>{limit.value}</bdi></dd>
                                                    </div>
                                                ))}
                                            </dl>
                                        )}
                                        {plan.features?.length > 0 && (
                                            <ul className="sp-plan-features" aria-label={copy.includes}>
                                                {plan.features.map((feature) => (
                                                    <li key={feature}>
                                                        <Icon name="check" className="h-4 w-4" />
                                                        {feature}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </Card.Content>
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}
