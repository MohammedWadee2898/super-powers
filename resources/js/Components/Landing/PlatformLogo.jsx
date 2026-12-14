/**
 * The Super Powers logo, from the platform identity (resources/brand/platform.json):
 * the one for dark backgrounds in the dark theme or on a dark band (`onDark`).
 * Replacing the files that identity names replaces the logo everywhere.
 */
export default function PlatformLogo({ platform, dark = false, onDark = false, className = 'sp-logo' }) {
    const { main, light } = platform.logos;

    return <img src={(dark || onDark) && light ? light : main} alt={`${platform.name} — ${platform.nameEnglish}`} className={className} width="236" height="48" />;
}
