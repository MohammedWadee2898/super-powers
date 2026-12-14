import { Link } from '@heroui/react';
import PlatformLogo from './PlatformLogo';

/** The closing call to request, then the platform's name, tagline and year. */
export default function LandingFooter({ copy, platform }) {
    return (
        <footer className="sp-footer">
            <div className="sp-container">
                <div className="sp-cta">
                    <div>
                        <h2 className="sp-cta-title">{copy.cta.title}</h2>
                        <p className="sp-cta-text">{copy.cta.text}</p>
                    </div>
                    <Link href="#contact" className="sp-btn sp-btn-amber">{copy.cta.button}</Link>
                </div>
                <div className="sp-footer-row">
                    <PlatformLogo platform={platform} onDark className="sp-logo sp-logo-footer" />
                    <p>{platform.tagline}</p>
                    <p>© <bdi dir="ltr">{new Date().getFullYear()}</bdi> {platform.nameEnglish}. {copy.footer.rights}</p>
                </div>
            </div>
        </footer>
    );
}
