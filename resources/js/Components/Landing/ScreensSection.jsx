import { useState } from 'react';
import { ToggleButton, ToggleButtonGroup } from '@heroui/react';
import SectionHeading from './SectionHeading';

/** Screens from the product: a desktop screen chosen from the segmented keys, beside two phone screens. */
export default function ScreensSection({ copy }) {
    const [shown, setShown] = useState(copy.items[0].id);
    const screen = copy.items.find((item) => item.id === shown) ?? copy.items[0];

    return (
        <section id="screens" className="sp-section" aria-labelledby="screens-title">
            <div className="sp-container">
                <SectionHeading id="screens-title" number="03" kicker={copy.kicker} title={copy.title} />
                <ToggleButtonGroup
                    aria-label={copy.label}
                    selectionMode="single"
                    disallowEmptySelection
                    selectedKeys={[screen.id]}
                    onSelectionChange={(keys) => {
                        const [next] = keys;

                        if (next) {
                            setShown(String(next));
                        }
                    }}
                    className="sp-seg"
                >
                    {copy.items.map((item) => (
                        <ToggleButton key={item.id} id={item.id} className="sp-seg-item">{item.label}</ToggleButton>
                    ))}
                </ToggleButtonGroup>
                <div className="sp-screens">
                    <figure className="sp-screen-desktop">
                        <div className="sp-screen-chrome" aria-hidden="true"><span /><span /><span /></div>
                        <img key={screen.id} src={screen.src} alt={screen.alt} width="1440" height="900" loading="lazy" />
                    </figure>
                    <div className="sp-screen-phones">
                        {copy.phone.map((phone) => (
                            <figure key={phone.src} className="sp-screen-phone">
                                <img src={phone.src} alt={phone.alt} width="390" height="844" loading="lazy" />
                            </figure>
                        ))}
                    </div>
                </div>
                <p className="sp-note">{copy.note}</p>
            </div>
        </section>
    );
}
