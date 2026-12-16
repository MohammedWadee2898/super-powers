import { Chip } from '@heroui/react';

/** A section's heading: its kicker as a soft chip, the title, and an optional lead. */
export default function SectionHeading({ id, kicker, title, lead, align = 'start' }) {
    return (
        <header className="sp-heading sp-reveal" data-align={align}>
            <Chip size="sm" variant="soft" color="accent" className="sp-kicker">{kicker}</Chip>
            <h2 id={id} className="sp-title">{title}</h2>
            {lead && <p className="sp-lead">{lead}</p>}
        </header>
    );
}
