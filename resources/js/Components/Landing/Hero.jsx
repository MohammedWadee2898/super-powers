import { buttonVariants, Chip, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import ProductPreview from './ProductPreview';

/**
 * The opening: the news chip, the promise in large type, the two ways on
 * (request, plans), what every company gets, and the product itself drawn
 * below in a lit frame, with the live events that run through it.
 */
export default function Hero({ copy }) {
    const [first, second, third] = copy.title;

    return (
        <section className="sp-hero" aria-labelledby="sp-hero-title">
            <div className="sp-hero-backdrop" aria-hidden="true">
                <span className="sp-hero-grid" />
                <span className="sp-hero-glow" />
            </div>

            <div className="sp-container sp-hero-head">
                <Link href="#app" className="sp-hero-badge">
                    <Chip size="sm" variant="primary" color="accent" className="sp-hero-badge-label">{copy.badge.label}</Chip>
                    <span>{copy.badge.text}</span>
                    <Icon name="chevron-left" className="sp-hero-badge-arrow h-4 w-4" />
                </Link>

                <h1 id="sp-hero-title" className="sp-hero-title">
                    <span>{first} </span>
                    <span>{second} </span>
                    <span className="sp-gradient-text">{third}</span>
                </h1>

                <p className="sp-hero-lead">{copy.lead}</p>

                <div className="sp-hero-actions">
                    <Link href="#contact" className={`${buttonVariants({ variant: 'primary', size: 'lg' })} sp-key-lg`}>
                        {copy.primary}
                        <Icon name="chevron-left" className="sp-key-arrow h-4 w-4" />
                    </Link>
                    <Link href="#pricing" className={`${buttonVariants({ variant: 'secondary', size: 'lg' })} sp-key-lg sp-key-soft`}>{copy.secondary}</Link>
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

            <div className="sp-container sp-hero-stage">
                <ProductPreview copy={copy} />
            </div>
        </section>
    );
}
