import { Link } from '@heroui/react';
import { useState } from 'react';
import Icon from '@/Components/UI/Icon';

/**
 * The phone the visitor holds: an iPhone or iPad (iPadOS reports itself as a
 * Mac with a touch screen), an Android phone, or anything else (a computer).
 */
export function deviceKind(userAgent = '', maxTouchPoints = 0) {
    if (/iPhone|iPad|iPod/i.test(userAgent) || (/Macintosh/i.test(userAgent) && maxTouchPoints > 1)) {
        return 'ios';
    }

    return /Android/i.test(userAgent) ? 'android' : 'desktop';
}

/**
 * The field app's ways in, by device: Android installs the APK first and may
 * open the web app; an iPhone or iPad only opens the web app, with the hint
 * to add it to the home screen, and is never offered the APK; a computer
 * gets both. Without a release out, the web app is the only way. The web app
 * opens at its company-code step (/app/company), which moves on to the
 * company's own /app.
 */
export default function AppLinks({ labels, downloadUrl = null, openUrl = '/app/company', primaryClassName, secondaryClassName, hintClassName }) {
    const [kind] = useState(() => (typeof navigator === 'undefined' ? 'desktop' : deviceKind(navigator.userAgent, navigator.maxTouchPoints)));

    if (kind === 'ios') {
        return (
            <>
                <Link href={openUrl} className={primaryClassName}>
                    <Icon name="device-phone-mobile" className="h-5 w-5" />
                    {labels.openIos}
                </Link>
                <p className={hintClassName}>{labels.iosHint}</p>
            </>
        );
    }

    const download = Boolean(downloadUrl);

    return (
        <>
            {download && (
                <Link href={downloadUrl} className={primaryClassName}>
                    <Icon name="arrow-down-tray" className="h-5 w-5" />
                    {labels.download}
                </Link>
            )}
            <Link href={openUrl} className={download ? secondaryClassName : primaryClassName}>
                {labels.open}
            </Link>
        </>
    );
}
