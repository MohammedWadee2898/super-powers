import { Button, Dropdown, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import PlatformLogo from './PlatformLogo';

export const SECTION_IDS = ['problem', 'features', 'screens', 'pricing', 'faq', 'contact'];

/**
 * The bar across the top: the platform's logo, the page's sections (a menu
 * on narrow screens), the language and theme keys, the sign-in and the
 * request key.
 */
export default function LandingHeader({ copy, platform, dark, onToggleTheme, onToggleLanguage }) {
    return (
        <header className="sp-header">
            <div className="sp-container sp-header-row">
                <Link href="#top" className="sp-header-logo" aria-label={platform.nameEnglish}>
                    <PlatformLogo platform={platform} dark={dark} />
                </Link>

                <nav aria-label={copy.sectionsMenu} className="sp-nav">
                    {SECTION_IDS.map((id) => (
                        <Link key={id} href={`#${id}`} className="sp-nav-link">{copy.nav[id]}</Link>
                    ))}
                </nav>

                <div className="sp-header-tools">
                    <Dropdown>
                        <Dropdown.Trigger className="button button--ghost button--icon-only sp-icon-key sp-nav-menu" aria-label={copy.sectionsMenu}>
                            <Icon name="menu" className="h-5 w-5" />
                        </Dropdown.Trigger>
                        <Dropdown.Popover className="gl-pop sp-pop" placement="bottom end">
                            <Dropdown.Menu aria-label={copy.sectionsMenu} onAction={(key) => document.getElementById(String(key))?.scrollIntoView({ behavior: 'smooth' })}>
                                {SECTION_IDS.map((id) => (
                                    <Dropdown.Item key={id} id={id} textValue={copy.nav[id]}>{copy.nav[id]}</Dropdown.Item>
                                ))}
                            </Dropdown.Menu>
                        </Dropdown.Popover>
                    </Dropdown>

                    <Button variant="ghost" className="sp-icon-key sp-lang-key" onPress={onToggleLanguage} aria-label={copy.switchTo}>
                        <span lang={copy.dir === 'rtl' ? 'en' : 'ar'}>{copy.switchTo}</span>
                    </Button>

                    <Button isIconOnly variant="ghost" className="sp-icon-key" onPress={onToggleTheme} aria-label={dark ? copy.themeToLight : copy.themeToDark}>
                        <Icon name={dark ? 'sun' : 'moon'} className="h-5 w-5" />
                    </Button>

                    <Link href="/login" className="sp-signin">{copy.signIn}</Link>

                    <Link href="#contact" className="sp-btn sp-btn-amber sp-btn-sm sp-header-cta">{copy.requestCta}</Link>
                </div>
            </div>
        </header>
    );
}
