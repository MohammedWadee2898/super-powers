import '../../../css/landing.css';
import { useEffect, useState } from 'react';
import { I18nProvider } from '@heroui/react';
import { Head, useForm, usePage } from '@inertiajs/react';
import AppSection from '@/Components/Landing/AppSection';
import FaqSection from '@/Components/Landing/FaqSection';
import FeaturesSection from '@/Components/Landing/FeaturesSection';
import Hero from '@/Components/Landing/Hero';
import HowSection from '@/Components/Landing/HowSection';
import LandingFooter from '@/Components/Landing/LandingFooter';
import LandingHeader from '@/Components/Landing/LandingHeader';
import PricingSection from '@/Components/Landing/PricingSection';
import ProblemSection from '@/Components/Landing/ProblemSection';
import RequestSection from '@/Components/Landing/RequestSection';
import TrustStrip from '@/Components/Landing/TrustStrip';
import { LANDING_COPY } from '@/Components/Landing/content';
import { useTheme } from '@/hooks/useTheme';

/**
 * The Super Powers landing page, in the platform's identity (not the
 * company's): the promise and the product drawn in the hero, why change,
 * what it does, how a company starts, the field app and its download, the
 * plans (the `plans` prop, managed by the owner in the platform panel),
 * common questions and the request to join. Arabic first, with English a
 * key away; light or dark as the visitor chooses.
 */
export default function LandingIndex({ platform, plans = [], whatsappNumber = null, appDownloadUrl = null }) {
    const { flash } = usePage();
    const { dark, changePreference } = useTheme();
    const [language, setLanguage] = useState('ar');
    const copy = LANDING_COPY[language];
    const form = useForm({ company_name: '', contact_name: '', phone: '', subscriber_count: '', plan: '', note: '' });

    // The whole document reads in the chosen language, its menus and pop-ups too, and goes back to Arabic on leaving.
    useEffect(() => {
        const root = document.documentElement;
        root.lang = language;
        root.dir = copy.dir;

        return () => {
            root.lang = 'ar';
            root.dir = 'rtl';
        };
    }, [language, copy.dir]);

    function choosePlan(planId) {
        form.setData('plan', planId);
        document.getElementById('contact')?.scrollIntoView({ behavior: 'smooth' });
    }

    return (
        // HeroUI's parts take their direction and keys from the locale, so they follow the chosen language too.
        <I18nProvider locale={language === 'ar' ? 'ar-u-nu-latn-ca-gregory' : 'en-US'}>
            <div id="top" className="sp-landing" lang={language} dir={copy.dir}>
                <Head title={`${platform.nameEnglish} — ${language === 'ar' ? platform.tagline : copy.hero.eyebrow}`} />
                <LandingHeader
                    copy={copy}
                    platform={platform}
                    dark={dark}
                    onToggleTheme={() => changePreference(dark ? 'light' : 'dark')}
                    onToggleLanguage={() => setLanguage(language === 'ar' ? 'en' : 'ar')}
                />
                <main>
                    <Hero copy={copy.hero} />
                    <TrustStrip copy={copy.strip} />
                    <ProblemSection copy={copy.problem} />
                    <FeaturesSection copy={copy.features} />
                    <HowSection copy={copy.how} />
                    <AppSection copy={copy.appSection} appLabels={copy.app} appDownloadUrl={appDownloadUrl} />
                    <PricingSection copy={copy.pricing} plans={plans} onChoosePlan={choosePlan} />
                    <FaqSection copy={copy.faq} />
                    <RequestSection copy={copy.contact} form={form} plans={plans} whatsappNumber={whatsappNumber} sent={Boolean(flash?.signupRequestSent)} />
                </main>
                <LandingFooter copy={copy} platform={platform} />
            </div>
        </I18nProvider>
    );
}

/** The landing stands alone: no signed-in shell around it, even for a signed-in visitor. */
LandingIndex.layout = (page) => page;
