/** A section's heading: its number and name on the power line, the title, and an optional lead. */
export default function SectionHeading({ id, number, kicker, title, lead, align = 'start' }) {
    return (
        <header className="sp-heading" data-align={align}>
            <p className="sp-kicker">
                <bdi dir="ltr" className="sp-kicker-number">{number}</bdi>
                <span className="sp-kicker-line" aria-hidden="true" />
                {kicker}
            </p>
            <h2 id={id} className="sp-title">{title}</h2>
            {lead && <p className="sp-lead">{lead}</p>}
        </header>
    );
}
