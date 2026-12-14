import '../../../css/platform.css';
import { Button, Description, Input, Label, Spinner, TextField } from '@heroui/react';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import PlatformLogo from '@/Components/Landing/PlatformLogo';

/**
 * The landing page's «sign in»: each company signs in on its own address,
 * so the visitor types the company's code and is sent to its sign-in page.
 */
export default function CompanySignIn() {
    const { platform } = usePage().props;

    return (
        <div className="sp-panel sp-panel-login" dir="rtl">
            <Head title={`تسجيل الدخول — ${platform.nameEnglish}`} />
            <div className="sp-card">
                <Link href="/" aria-label={platform.nameEnglish}>
                    <PlatformLogo platform={platform} className="sp-panel-logo" />
                </Link>
                <h1 className="mb-2 text-2xl font-extrabold">الدخول إلى شركتك</h1>
                <p className="sp-muted mb-4">اكتب رمز شركتك لننقلك إلى صفحة الدخول الخاصة بها.</p>
                <Form action="/login" method="post" disableWhileProcessing data-errors-inline className="space-y-4">
                    {({ errors, processing }) => (
                        <>
                            <TextField name="code" isRequired autoComplete="organization">
                                <Label>رمز الشركة</Label>
                                <Input dir="ltr" autoFocus spellCheck={false} autoCapitalize="none" />
                                <Description>تجده في رابط شركتك أو عند مديرها.</Description>
                            </TextField>
                            {errors.code && <p className="sp-error" role="alert">{errors.code}</p>}
                            <Button type="submit" size="lg" fullWidth isPending={processing}>
                                {processing ? <><Spinner size="sm" color="current" />جارٍ الانتقال</> : 'متابعة'}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </div>
    );
}

CompanySignIn.layout = (page) => page;
