/** A section's heading: the title and an optional lead, at the start of the line. */
export default function SectionHeading({ id, title, lead }) {
    return (
        <header className="sp-heading">
            <h2 id={id} className="sp-title">{title}</h2>
            {lead && <p className="sp-lead">{lead}</p>}
        </header>
    );
}
