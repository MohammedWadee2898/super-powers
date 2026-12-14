import { useBrand } from '@/hooks/useBrand';

/**
 * The company's logo. In the dark theme, or on a dark card (`onDark`), it
 * sits on a light chip (windows.css), so any logo stays visible whatever
 * its colours.
 */
export default function BrandLogo({ className = '', alt, onDark = false, ...props }) {
    const brand = useBrand();

    return <img src={brand.logo} alt={alt ?? `شعار ${brand.name}`} className={`brand-logo ${onDark ? 'is-on-dark' : ''} ${className}`} {...props} />;
}
