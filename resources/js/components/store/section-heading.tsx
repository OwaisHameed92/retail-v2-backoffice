import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

/** A store page section's title, with an optional line under it and a link on the right (home, product and info sections). */
export function SectionHeading({ title, sub, link, id }: { title: string; sub?: string; link?: { href: string; label: string }; id?: string }) {
    return (
        <div className="flex items-end justify-between gap-4">
            <div className="flex min-w-0 flex-col gap-1">
                <h2 id={id} className="font-display text-[22px] leading-tight font-bold tracking-[-0.02em] break-words sm:text-[28px]">
                    {title}
                </h2>
                {sub && <p className="text-muted text-sm">{sub}</p>}
            </div>
            {link && (
                <Link
                    href={link.href}
                    className="text-brand-text group inline-flex min-h-11 shrink-0 items-center gap-1 text-sm font-semibold underline-offset-4 hover:underline"
                >
                    {link.label}
                    <ArrowRight aria-hidden="true" className="size-4 transition-transform group-hover:translate-x-0.5" />
                </Link>
            )}
        </div>
    );
}
