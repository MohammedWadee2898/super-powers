import { Link } from '@heroui/react';
import AppLinks from './AppLinks';
import PlatformLogo from './PlatformLogo';

/** The closing call to request and the field app's ways in (AppLinks: by device), then the platform's name, tagline and year. */
export default function LandingFooter({ copy, platform, appDownloadUrl = null }) {
    return (
        <footer className="sp-footer">
            <div className="sp-container">
                <div className="sp-cta">
                    <div>
                        <h2 className="sp-cta-title">{copy.cta.title}</h2>
                        <p className="sp-cta-text">{copy.cta.text}</p>
                    </div>
                    <div className="sp-hero-actions">
                        <AppLinks
                            labels={copy.app}
                            downloadUrl={appDownloadUrl}
                            primaryClassName="sp-btn sp-btn-ghost-light"
                            secondaryClassName="sp-btn sp-btn-text-light"
                            hintClassName="sp-app-hint"
                        />
                        <Link href="#contact" className="sp-btn sp-btn-amber">{copy.cta.button}</Link>
                    </div>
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
