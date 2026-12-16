import { Alert, Button, buttonVariants, FieldError, Label, Link, Spinner, TextField } from '@heroui/react';
import { ChoiceSelect, TextArea, TextInput } from '@/Components/UI';
import Icon from '@/Components/UI/Icon';
import SectionHeading from './SectionHeading';
import { whatsappLink } from './whatsappLink';

/** One text field of the request form: HeroUI's TextField with the kit's input, its label and its error. */
function Field({ form, name, label, type = 'text', isRequired = false, multiline = false, ...inputProps }) {
    return (
        <TextField
            name={name}
            type={type}
            value={String(form.data[name] ?? '')}
            onChange={(value) => form.setData(name, value)}
            isRequired={isRequired}
            isInvalid={Boolean(form.errors[name])}
            className={`sp-field ${multiline ? 'sp-field-wide' : ''}`}
        >
            <Label className="sp-label">{label}</Label>
            {multiline ? <TextArea rows={3} className="sp-input" {...inputProps} /> : <TextInput className="sp-input" {...inputProps} />}
            <FieldError className="sp-error">{form.errors[name]}</FieldError>
        </TextField>
    );
}

/**
 * The request to join (there is no sign-up: the owner creates companies):
 * the form, sent to the server, and beside it a WhatsApp key that opens a
 * chat with the platform's number, prefilled with what was typed. The key
 * is hidden while no number is configured.
 */
export default function RequestSection({ copy, form, plans, whatsappNumber, sent }) {
    const { fields } = copy;
    const planName = plans.find((plan) => plan.id === form.data.plan)?.name ?? '';
    const whatsapp = whatsappLink(whatsappNumber, form.data, { intro: copy.whatsappIntro, fields }, planName);

    function submit(event) {
        event.preventDefault();
        form.post('/requests', { preserveScroll: true, preserveState: true, onSuccess: () => form.reset() });
    }

    return (
        <section id="contact" className="sp-section" aria-labelledby="contact-title">
            <div className="sp-container sp-contact-row">
                <div className="sp-contact-intro">
                    <SectionHeading id="contact-title" kicker={copy.kicker} title={copy.title} lead={copy.lead} />
                    <ol className="sp-contact-steps sp-reveal">
                        {copy.steps.map((step, index) => (
                            <li key={step}>
                                <bdi dir="ltr" className="sp-contact-step-number">{index + 1}</bdi>
                                {step}
                            </li>
                        ))}
                    </ol>
                </div>

                <form onSubmit={submit} data-errors-inline className="sp-panel sp-request sp-reveal" aria-labelledby="contact-title">
                    {sent && (
                        <Alert status="success" className="sp-request-sent">
                            <Alert.Indicator />
                            <Alert.Content>
                                <Alert.Title>{copy.sentTitle}</Alert.Title>
                                <Alert.Description>{copy.sentText}</Alert.Description>
                            </Alert.Content>
                        </Alert>
                    )}

                    {form.errors.form && (
                        <Alert status="danger" className="sp-request-sent">
                            <Alert.Indicator />
                            <Alert.Content>
                                <Alert.Description>{form.errors.form}</Alert.Description>
                            </Alert.Content>
                        </Alert>
                    )}

                    <div className="sp-request-grid">
                        <Field form={form} name="company_name" label={fields.company} isRequired autoComplete="organization" maxLength={120} />
                        <Field form={form} name="contact_name" label={fields.contact} isRequired autoComplete="name" maxLength={120} />
                        <Field form={form} name="phone" label={fields.phone} isRequired type="tel" dir="ltr" autoComplete="tel" inputMode="tel" maxLength={20} />
                        <Field form={form} name="subscriber_count" label={fields.subscribers} dir="ltr" inputMode="numeric" pattern="[0-9]*" maxLength={7} />
                        <div className="sp-field sp-field-wide">
                            <label htmlFor="sp-plan" className="sp-label">{fields.plan}</label>
                            <ChoiceSelect id="sp-plan" name="plan" aria-label={fields.plan} value={form.data.plan} onChange={(event) => form.setData('plan', event.target.value)} className="sp-select">
                                <option value="">{fields.planNone}</option>
                                {plans.map((plan) => (
                                    <option key={plan.id} value={plan.id}>{plan.name}</option>
                                ))}
                            </ChoiceSelect>
                            {form.errors.plan && <p className="sp-error" role="alert">{form.errors.plan}</p>}
                        </div>
                        <Field form={form} name="note" label={fields.note} multiline placeholder={fields.notePlaceholder} maxLength={1000} />
                    </div>

                    <div className="sp-request-actions">
                        <Button type="submit" size="lg" isPending={form.processing} className="sp-key-lg">
                            {form.processing ? <><Spinner size="sm" color="current" />{copy.sending}</> : <><Icon name="send" className="h-4 w-4" />{copy.submit}</>}
                        </Button>
                        {whatsapp && (
                            <Link href={whatsapp} target="_blank" rel="noopener noreferrer" className={`${buttonVariants({ variant: 'secondary', size: 'lg' })} sp-key-lg sp-key-soft sp-whatsapp`}>
                                <Icon name="chat" className="h-4 w-4" />
                                {copy.whatsapp}
                            </Link>
                        )}
                    </div>
                </form>
            </div>
        </section>
    );
}
