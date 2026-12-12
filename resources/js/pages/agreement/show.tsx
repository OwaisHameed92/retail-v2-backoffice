import BrandLogo from '@/components/brand-logo';
import { FormField } from '@/components/shared/form-section';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Download, FileSignature } from 'lucide-react';
import { FormEventHandler } from 'react';

interface AgreementView {
    name: string;
    details: { label: string; value: string }[];
    /** Rendered on the server from the text sent, raw HTML escaped. */
    html: string;
    signedAt: string | null;
    signedName: string | null;
}

interface Props {
    token: string;
    supportEmail: string;
    agreement: AgreementView | null;
}

/** The public customer agreement page (owner 2026-12-13): read the terms and sign, or see who signed. */
export default function AgreementShow({ token, supportEmail, agreement }: Props) {
    const year = new Date().getFullYear();

    return (
        <div className="bg-background min-h-dvh">
            <Head title="Customer agreement" />
            <header className="border-border border-b">
                <div className="mx-auto flex max-w-3xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <BrandLogo className="h-9" />
                </div>
            </header>

            <main className="mx-auto grid max-w-3xl gap-6 px-4 py-8 sm:px-6">
                {agreement === null ? (
                    <div className="grid gap-3">
                        <h1 className="text-foreground text-2xl font-semibold tracking-[-0.02em]">This link no longer works</h1>
                        <p className="text-muted-foreground">
                            A newer email with a new link may have been sent. Use the link in the latest email, or contact us at{' '}
                            <a href={`mailto:${supportEmail}`} className="text-primary underline">
                                {supportEmail}
                            </a>{' '}
                            and we will send you a new one.
                        </p>
                    </div>
                ) : (
                    <>
                        <div className="grid gap-2">
                            <h1 className="text-foreground text-2xl font-semibold tracking-[-0.02em]">Customer agreement</h1>
                            <p className="text-muted-foreground">
                                {agreement.signedAt
                                    ? 'Thank you, this agreement is signed. You can download your copy below.'
                                    : 'Please read the agreement below. To sign, type your full name at the bottom and tick the box.'}
                            </p>
                        </div>

                        {agreement.signedAt && <Signed agreement={agreement} token={token} />}

                        <dl className="border-border grid gap-x-6 gap-y-2 rounded-lg border p-4 text-sm sm:grid-cols-[10rem_minmax(0,1fr)]">
                            {agreement.details.map((row) => (
                                <div key={row.label} className="contents">
                                    <dt className="text-muted-foreground">{row.label}</dt>
                                    <dd className="text-foreground font-medium">{row.value}</dd>
                                </div>
                            ))}
                        </dl>

                        <article
                            className={cn(
                                'text-foreground grid gap-3 text-[15px] leading-7',
                                '[&_a]:text-primary [&_a]:underline [&_h1]:text-xl [&_h1]:font-semibold [&_h2]:mt-4 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:font-semibold',
                                '[&_ol]:list-decimal [&_ol]:space-y-1 [&_ol]:pl-6 [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-6',
                                '[&_blockquote]:border-warning [&_blockquote]:bg-warning-soft [&_blockquote]:rounded-lg [&_blockquote]:border-l-4 [&_blockquote]:p-4',
                            )}
                            dangerouslySetInnerHTML={{ __html: agreement.html }}
                        />

                        {!agreement.signedAt && <SignForm token={token} name={agreement.name} />}
                    </>
                )}
            </main>

            <footer className="border-border text-muted-foreground border-t py-6 text-center text-xs">© {year} Switch &amp; Save.</footer>
        </div>
    );
}

function Signed({ agreement, token }: { agreement: AgreementView; token: string }) {
    return (
        <Alert variant="success">
            <CheckCircle2 className="size-4" />
            <AlertDescription className="flex flex-wrap items-center justify-between gap-3">
                <span>
                    Signed by <strong>{agreement.signedName}</strong> on {agreement.signedAt}. A copy was emailed to you.
                </span>
                <Button asChild size="sm" variant="outline">
                    <a href={route('agreement.pdf', token)}>
                        <Download />
                        Download PDF
                    </a>
                </Button>
            </AlertDescription>
        </Alert>
    );
}

function SignForm({ token, name }: { token: string; name: string }) {
    const { data, setData, post, processing, errors } = useForm<{ name: string; agree: boolean }>({ name: '', agree: false });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('agreement.sign', token), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="border-border grid gap-5 rounded-lg border p-5">
            <div className="flex items-center gap-2 font-semibold">
                <FileSignature className="text-muted-foreground size-5" />
                Sign the agreement
            </div>

            <FormField id="name" label="Your full name" error={errors.name}>
                <Input
                    id="name"
                    required
                    autoComplete="name"
                    maxLength={120}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    placeholder={name}
                    aria-invalid={!!errors.name || undefined}
                    aria-describedby={errors.name ? 'name-error' : undefined}
                />
            </FormField>

            <div className="grid gap-2">
                <div className="flex items-start gap-2.5">
                    <Checkbox id="agree" checked={data.agree} onCheckedChange={(checked) => setData('agree', checked === true)} className="mt-0.5" />
                    <Label htmlFor="agree" className="leading-5 font-normal">
                        I have read this agreement and I agree to it on behalf of the business named above, which I am authorised to do.
                    </Label>
                </div>
                {errors.agree && <p className="text-danger-foreground text-[13px] leading-5">{errors.agree}</p>}
            </div>

            <div>
                <Button type="submit" disabled={processing}>
                    <FileSignature />
                    {processing ? 'Signing…' : 'Sign agreement'}
                </Button>
            </div>
            <p className="text-muted-foreground text-[13px] leading-5">
                Typing your name and pressing “Sign agreement” is your electronic signature. We record the time, your IP address and browser with it.
            </p>
        </form>
    );
}
