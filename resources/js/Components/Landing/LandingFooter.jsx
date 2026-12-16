import { buttonVariants, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import { SECTION_IDS } from './LandingHeader';
import LandingLogo from './LandingLogo';

/** The closing call to request in a lit band, then the platform's mark, its links and the year. */
export default function LandingFooter({ copy, platform }) {
    return (
        <footer className="sp-footer">
            <div className="sp-container">
                <div className="sp-cta sp-reveal">
                    <span className="sp-cta-glow" aria-hidden="true" />
                    <h2 className="sp-cta-title">{copy.cta.title}</h2>
                    <p className="sp-cta-text">{copy.cta.text}</p>
                    <div className="sp-cta-actions">
                        <Link href="#contact" className={`${buttonVariants({ variant: 'primary', size: 'lg' })} sp-key-lg`}>
                            {copy.cta.button}
                            <Icon name="chevron-left" className="sp-key-arrow h-4 w-4" />
                        </Link>
                        <Link href="#pricing" className={`${buttonVariants({ variant: 'secondary', size: 'lg' })} sp-key-lg sp-key-soft`}>{copy.cta.secondary}</Link>
                    </div>
                </div>

                <div className="sp-footer-grid">
                    <div className="sp-footer-brand">
                        <LandingLogo platform={platform} />
                        <p>{platform.tagline}</p>
                    </div>
                    <nav aria-label={copy.footer.product} className="sp-footer-col">
                        <h2>{copy.footer.product}</h2>
                        {SECTION_IDS.map((id) => <Link key={id} href={`#${id}`}>{copy.nav[id]}</Link>)}
                    </nav>
                    <nav aria-label={copy.footer.account} className="sp-footer-col">
                        <h2>{copy.footer.account}</h2>
                        <Link href="/login">{copy.footer.companySignIn}</Link>
                        <Link href="#contact">{copy.footer.request}</Link>
                    </nav>
                </div>

                <p className="sp-footer-legal">© <bdi dir="ltr">{new Date().getFullYear()}</bdi> {platform.nameEnglish}. {copy.footer.rights}</p>
            </div>
        </footer>
    );
}
