import { useEffect } from 'react';
import { Link, router, usePoll } from '@inertiajs/react';
import { Spinner } from '@heroui/react';
import PlatformLayout, { standalone } from '@/Components/Platform/PlatformLayout';
import { Notice, PrimaryKey, WhatsAppKey } from '@/Components/UI';
import { notify } from '@/lib/notify';

/**
 * A company being prepared: the page asks again every few seconds until it
 * is ready or has failed. Once ready it shows the sign-in address and the
 * first Super Admin's password until «تم النسخ», then never again.
 */
export default function Provisioning({ provisioning, credentials }) {
    const pending = ['pending', 'running'].includes(provisioning.status);
    const { stop } = usePoll(3000, {}, { autoStart: pending });

    // Once it is ready the password is shown and gone from the server: asking again would hide it.
    useEffect(() => {
        if (!pending) {
            stop();
        }
    }, [pending, stop]);

    function copy(text) {
        navigator.clipboard?.writeText(text).then(() => notify('تم النسخ.', 'success'));
    }

    return (
        <PlatformLayout title={provisioning.name} description={<bdi dir="ltr">{provisioning.domain}</bdi>}>
            <section className="sp-card" aria-live="polite">
                {pending && (
                    <p className="flex items-center gap-3 text-lg font-bold">
                        <Spinner size="sm" />
                        جارٍ تجهيز الشركة: قاعدتها وجداولها ومديرها الأول…
                    </p>
                )}

                {provisioning.status === 'failed' && (
                    <Notice tone="danger" title="تعذّر تجهيز الشركة" role="alert">
                        {provisioning.error}
                        <div className="mt-2"><Link href="/panel/companies/create" className="font-bold underline">حاول مرة أخرى</Link></div>
                    </Notice>
                )}

                {provisioning.status === 'ready' && credentials && (
                    <div className="sp-stack">
                        <Notice tone="success" title="الشركة جاهزة">أرسل بيانات الدخول للشركة بواتساب أو انسخها، ثم اضغط «تم النسخ»: بعدها لا تظهر كلمة المرور مرة أخرى. يُطلب من المدير تغييرها عند أول دخول.</Notice>
                        <Secret label="رابط الدخول" value={provisioning.loginUrl} onCopy={copy} />
                        <Secret label="اسم المستخدم" value={credentials.username} onCopy={copy} />
                        <Secret label="كلمة المرور" value={credentials.password} onCopy={copy} />
                        <div className="sp-actions">
                            {provisioning.whatsapp && <WhatsAppKey href={provisioning.whatsapp}>إرسال بواتساب</WhatsAppKey>}
                            <PrimaryKey type="button" onClick={() => router.post(`/panel/provisionings/${provisioning.id}/copied`)}>تم النسخ</PrimaryKey>
                        </div>
                    </div>
                )}

                {provisioning.status === 'ready' && !credentials && (
                    <div className="sp-stack">
                        <Notice tone="info" title="الشركة جاهزة">عُرضت كلمة مرور المدير مرة واحدة من قبل. يغيّرها المدير من داخل الشركة.</Notice>
                        <Secret label="رابط الدخول" value={provisioning.loginUrl} onCopy={copy} />
                        {provisioning.whatsapp && <div className="sp-actions"><WhatsAppKey href={provisioning.whatsapp}>إرسال الرابط بواتساب</WhatsAppKey></div>}
                    </div>
                )}

                <div className="sp-actions">
                    <Link href={provisioning.status === 'ready' ? `/panel/companies/${provisioning.tenant_id}` : '/panel'} className="font-bold underline">
                        {provisioning.status === 'ready' ? 'صفحة الشركة' : 'الشركات'}
                    </Link>
                </div>
            </section>
        </PlatformLayout>
    );
}

function Secret({ label, value, onCopy }) {
    return (
        <div className="sp-field">
            <span>{label}</span>
            <div className="sp-secret">
                <bdi dir="ltr">{value}</bdi>
                <button type="button" className="font-bold underline" onClick={() => onCopy(value)}>نسخ</button>
            </div>
        </div>
    );
}

Provisioning.layout = standalone;
