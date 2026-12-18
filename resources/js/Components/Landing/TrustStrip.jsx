import Icon from '@/Components/UI/Icon';

/** A quiet band under the hero: what every company gets, whatever its plan. */
export default function TrustStrip({ copy }) {
    return (
        <section className="sp-strip" aria-label={copy.label}>
            <div className="sp-container">
                <ul className="sp-strip-list">
                    {copy.items.map((item) => (
                        <li key={item.text}>
                            <span className="sp-strip-icon" aria-hidden="true"><Icon name={item.icon} className="h-[18px] w-[18px]" /></span>
                            {item.text}
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
