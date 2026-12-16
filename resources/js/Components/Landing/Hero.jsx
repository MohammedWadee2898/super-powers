import { buttonVariants, Link } from '@heroui/react';
import ProductPreview from './ProductPreview';

/**
 * The opening: the promise in large type at the start of the line, the two
 * ways on (request, plans), and the product itself drawn below it.
 */
export default function Hero({ copy }) {
    return (
        <section className="sp-hero" aria-labelledby="sp-hero-title">
            <div className="sp-container sp-hero-head">
                <h1 id="sp-hero-title" className="sp-hero-title">
                    {copy.title.map((line) => <span key={line}>{line} </span>)}
                </h1>

                <div className="sp-hero-side">
                    <p className="sp-hero-lead">{copy.lead}</p>
                    <div className="sp-hero-actions">
                        <Link href="#contact" className={`${buttonVariants({ variant: 'primary', size: 'lg' })} sp-key-lg`}>{copy.primary}</Link>
                        <Link href="#pricing" className={`${buttonVariants({ variant: 'secondary', size: 'lg' })} sp-key-lg sp-key-soft`}>{copy.secondary}</Link>
                    </div>
                </div>
            </div>

            <div className="sp-container sp-hero-stage">
                <ProductPreview copy={copy} />
            </div>
        </section>
    );
}
