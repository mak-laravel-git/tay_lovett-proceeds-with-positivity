import { Link, usePage } from '@inertiajs/react';
import {
    footerDisclosure,
    footerGroups,
    publicPages,
} from '@/lib/public-pages';

/**
 * The footer of every page a visitor can read without logging in. It links all the information pages, so the
 * policies are never more than one click away, and it carries the short earnings disclosure.
 */
export function PublicFooter() {
    const { site } = usePage().props;

    return (
        <footer className="bg-night-1 px-5 pt-10 pb-8 text-mist-dim">
            <div className="mx-auto w-full max-w-242.5">
                <nav
                    aria-label="Footer"
                    className="grid grid-cols-2 gap-x-6 gap-y-8 min-[761px]:grid-cols-4"
                >
                    {footerGroups.map((group) => (
                        <div key={group.title}>
                            <h2 className="text-xs font-black tracking-[1.7px] text-white uppercase">
                                {group.title}
                            </h2>
                            <ul className="mt-3 grid gap-2 text-sm">
                                {group.links.map((link) => (
                                    <li key={link.href}>
                                        <Link
                                            href={link.href}
                                            className="text-sky underline-offset-4 hover:underline"
                                        >
                                            {link.short}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>
                <p className="mt-8 border-t border-white/10 pt-6 text-xs leading-relaxed">
                    {footerDisclosure}
                </p>
                <p className="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                    <span>{site.footer_text || site.name}</span>
                    <span aria-hidden>·</span>
                    <Link
                        href={publicPages.contact.href}
                        className="text-sky underline-offset-4 hover:underline"
                    >
                        Contact
                    </Link>
                </p>
            </div>
        </footer>
    );
}
