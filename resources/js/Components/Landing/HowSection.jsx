import SectionHeading from './SectionHeading';

/** From request to first collection: four numbered steps joined by one line. */
export default function HowSection({ copy }) {
    return (
        <section id="how" className="sp-section" aria-labelledby="how-title">
            <div className="sp-container">
                <SectionHeading id="how-title" title={copy.title} />
                <ol className="sp-steps">
                    {copy.steps.map((step, index) => (
                        <li key={step.title} className="sp-step">
                            <span className="sp-step-node" aria-hidden="true"><bdi dir="ltr">{index + 1}</bdi></span>
                            <h3 className="sp-step-title">{step.title}</h3>
                            <p className="sp-step-text">{step.text}</p>
                        </li>
                    ))}
                </ol>
            </div>
        </section>
    );
}
