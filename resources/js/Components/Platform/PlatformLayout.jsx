import '../../../css/platform.css';
import { Button, Dropdown } from '@heroui/react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import Icon from '@/Components/UI/Icon';
import Notice from '@/Components/UI/Notice';
import PlatformLogo from '@/Components/Landing/PlatformLogo';
import { useTheme } from '@/hooks/useTheme';

/** The panel's sections, each shown to the roles that work in it (`area`; none: every role). */
const LINKS = [
    { href: '/panel', label: 'الشركات', icon: 'office', match: ['/panel', '/panel/companies', '/panel/provisionings'] },
    { href: '/panel/plans', label: 'الخطط', icon: 'layers', match: ['/panel/plans'] },
    { href: '/panel/requests', label: 'الطلبات', icon: 'note', area: 'requests', match: ['/panel/requests'], count: 'newRequests' },
    { href: '/panel/identity', label: 'هوية المنصة', icon: 'swatch', area: 'identity', match: ['/panel/identity'] },
    { href: '/panel/audit', label: 'السجل', icon: 'history', area: 'audit', match: ['/panel/audit'] },
];

function isCurrent(link, url) {
    const path = url.split('?')[0];

    return link.href === '/panel' ? link.match.some((prefix) => path === prefix || (prefix !== '/panel' && path.startsWith(prefix))) : link.match.some((prefix) => path.startsWith(prefix));
}

/**
 * The platform panel's frame, in the Super Powers identity (not any
 * company's): the navy bar with the sections the account's role works in,
 * the waiting requests' count, the theme key and the account menu; the
 * owner's alerts about the platform's running (HealthCheck); then the
 * page's title, its keys and the page.
 */
export default function PlatformLayout({ title, description = null, actions = null, children }) {
    const { props, url } = usePage();
    const { platform, admin } = props;
    const { dark, changePreference } = useTheme();

    return (
        <div className="sp-panel" dir="rtl">
            <Head title={`${title} — ${platform.nameEnglish}`} />
            <header className="sp-panel-bar">
                <div className="sp-panel-bar-row">
                    <Link href="/panel" aria-label={platform.nameEnglish}>
                        <PlatformLogo platform={platform} onDark className="sp-panel-logo" />
                    </Link>
                    <nav className="sp-panel-nav" aria-label="أقسام لوحة المنصة">
                        {LINKS.filter((link) => !link.area || admin?.can?.[link.area]).map((link) => (
                            <Link key={link.href} href={link.href} aria-current={isCurrent(link, url) ? 'page' : undefined}>
                                <Icon name={link.icon} className="h-4 w-4" />
                                {link.label}
                                {link.count && props[link.count] > 0 && <span className="sp-panel-count" role="img" aria-label={`${props[link.count]} جديد`}><bdi dir="ltr">{props[link.count]}</bdi></span>}
                            </Link>
                        ))}
                    </nav>
                    <div className="sp-panel-tools">
                        <Button isIconOnly variant="ghost" className="sp-panel-icon" onPress={() => changePreference(dark ? 'light' : 'dark')} aria-label={dark ? 'الوضع الفاتح' : 'الوضع الداكن'}>
                            <Icon name={dark ? 'sun' : 'moon'} className="h-5 w-5" />
                        </Button>
                        <Dropdown>
                            <Dropdown.Trigger className="button button--ghost button--icon-only sp-panel-icon" aria-label={`حساب ${admin?.name ?? ''}`}>
                                <Icon name="user-circle" className="h-6 w-6" />
                            </Dropdown.Trigger>
                            <Dropdown.Popover className="gl-pop" placement="bottom end">
                                <Dropdown.Menu aria-label="الحساب" onAction={(key) => key === 'logout' && router.post('/panel/logout')}>
                                    <Dropdown.Item id="who" textValue={admin?.name} isDisabled>
                                        {admin?.name} · {admin?.roleLabel}
                                    </Dropdown.Item>
                                    <Dropdown.Item id="logout" textValue="تسجيل الخروج">
                                        <Icon name="logout" className="h-4 w-4" />
                                        تسجيل الخروج
                                    </Dropdown.Item>
                                </Dropdown.Menu>
                            </Dropdown.Popover>
                        </Dropdown>
                    </div>
                </div>
            </header>
            <main className="sp-panel-main">
                {props.systemAlerts?.length > 0 && (
                    <section className="sp-panel-alerts" aria-label="حالة المنصة">
                        {props.systemAlerts.map((alert) => <Notice key={alert.message} tone={alert.tone}>{alert.message}</Notice>)}
                    </section>
                )}
                <div className="sp-panel-head">
                    <div>
                        <h1>{title}</h1>
                        {description && <p>{description}</p>}
                    </div>
                    {actions}
                </div>
                {children}
            </main>
        </div>
    );
}

/** A page's own layout: the panel pages draw PlatformLayout themselves, outside the company shell. */
export const standalone = (page) => page;
