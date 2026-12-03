/**
 * The public information pages and where each one is linked. The paths are the routes registered in
 * routes/web.php from App\Support\LegalDefaults; keep the three in step when a page is added or renamed.
 */
export type PublicPage = {
    title: string;
    short: string;
    href: string;
};

export const publicPages = {
    privacy: {
        title: 'Privacy Policy',
        short: 'Privacy Policy',
        href: '/privacy',
    },
    terms: {
        title: 'Terms and Conditions',
        short: 'Terms & Conditions',
        href: '/terms',
    },
    cookies: {
        title: 'Cookie Policy',
        short: 'Cookie Policy',
        href: '/cookies',
    },
    rewards: {
        title: 'Rewards & Earnings Policy',
        short: 'Rewards & Earnings',
        href: '/rewards-policy',
    },
    about: { title: 'About Us', short: 'About', href: '/about' },
    contact: { title: 'Contact Us', short: 'Contact', href: '/contact' },
    guidelines: {
        title: 'Community Guidelines',
        short: 'Community Guidelines',
        href: '/community-guidelines',
    },
    howItWorks: {
        title: 'How It Works',
        short: 'How It Works',
        href: '/how-it-works',
    },
    advertising: {
        title: 'Advertising Disclosure',
        short: 'Advertising Disclosure',
        href: '/advertising-disclosure',
    },
    faq: { title: 'FAQ', short: 'FAQ', href: '/faq' },
    howToUse: { title: 'How to Use', short: 'How to Use', href: '/how-to-use' },
} satisfies Record<string, PublicPage>;

/** The footer, organised the way the content pack recommends. */
export const footerGroups: { title: string; links: PublicPage[] }[] = [
    {
        title: 'Explore',
        links: [
            { title: 'Home', short: 'Home', href: '/' },
            publicPages.howItWorks,
            publicPages.howToUse,
            publicPages.about,
            publicPages.faq,
        ],
    },
    {
        title: 'Earning',
        links: [publicPages.rewards, publicPages.advertising],
    },
    {
        title: 'Support',
        links: [publicPages.contact, publicPages.guidelines],
    },
    {
        title: 'Legal',
        links: [publicPages.privacy, publicPages.terms, publicPages.cookies],
    },
];

/** Shown in every public footer. Wording from the content pack: it must not promise earnings. */
export const footerDisclosure =
    'Proceeds With Positivity provides AI-assisted inspirational content. Advertisements and optional third-party survey opportunities may appear where available. No earnings are guaranteed. Standard ad views and quote views do not automatically generate user rewards. See our Rewards & Earnings Policy for details.';
