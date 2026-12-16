import { Button, buttonVariants, Dropdown, Link } from '@heroui/react';
import Icon from '@/Components/UI/Icon';
import LandingLogo from './LandingLogo';

export const SECTION_IDS = ['features', 'how', 'app', 'pricing', 'faq'];

/**
 * The floating glass bar: the platform's mark, the page's sections (a menu
 * on narrow screens), the language and theme keys, the sign-in and the
 * request key.
 */
export default function LandingHeader({ copy, platform, dark, onToggleTheme, onToggleLanguage }) {
    return (
        <header className="sp-header">
            <div className="sp-header-bar">
                <Link href="#top" className="sp-header-logo" aria-label={platform.nameEnglish}>
                    <LandingLogo platform={platform} />
                </Link>

                <nav aria-label={copy.sectionsMenu} className="sp-nav">
                    {SECTION_IDS.map((id) => (
                        <Link key={id} href={`#${id}`} className="sp-nav-link">{copy.nav[id]}</Link>
                    ))}
                </nav>

                <div className="sp-header-tools">
                    <Button variant="ghost" size="sm" className="sp-tool sp-lang-key" onPress={onToggleLanguage} aria-label={copy.switchTo}>
                        <span lang={copy.dir === 'rtl' ? 'en' : 'ar'}>{copy.switchTo}</span>
                    </Button>
                    <Button isIconOnly variant="ghost" size="sm" className="sp-tool" onPress={onToggleTheme} aria-label={dark ? copy.themeToLight : copy.themeToDark}>
                        <Icon name={dark ? 'sun' : 'moon'} className="h-[18px] w-[18px]" />
                    </Button>
                    <Link href="/login" className="sp-signin">{copy.signIn}</Link>
                    <Link href="#contact" className={`${buttonVariants({ variant: 'primary', size: 'sm' })} sp-header-cta`}>{copy.requestCta}</Link>
                    <Dropdown>
                        <Dropdown.Trigger className={`${buttonVariants({ variant: 'ghost', size: 'sm', isIconOnly: true })} sp-tool sp-nav-menu`} aria-label={copy.sectionsMenu}>
                            <Icon name="menu" className="h-5 w-5" />
                        </Dropdown.Trigger>
                        <Dropdown.Popover className="sp-pop" placement="bottom end">
                            <Dropdown.Menu aria-label={copy.sectionsMenu} onAction={(key) => document.getElementById(String(key))?.scrollIntoView({ behavior: 'smooth' })}>
                                {[...SECTION_IDS, 'contact'].map((id) => (
                                    <Dropdown.Item key={id} id={id} textValue={copy.nav[id] ?? copy.requestCta}>{copy.nav[id] ?? copy.requestCta}</Dropdown.Item>
                                ))}
                            </Dropdown.Menu>
                        </Dropdown.Popover>
                    </Dropdown>
                </div>
            </div>
        </header>
    );
}
