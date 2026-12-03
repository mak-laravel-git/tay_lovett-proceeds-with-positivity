import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BadgeCheck,
    Bookmark,
    Check,
    CircleDollarSign,
    CircleOff,
    ClipboardList,
    Coins,
    Compass,
    Hourglass,
    House,
    ListChecks,
    LogIn,
    type LucideIcon,
    MessagesSquare,
    PenLine,
    Share2,
    ShieldCheck,
    UserPlus,
    UserRound,
    Wallet,
    X,
} from 'lucide-react';
import { Fragment, type ReactNode } from 'react';
import { DisplayAdSlot, useBetweenAds } from '@/components/ads/display-ad-slot';
import { LegalDocument } from '@/components/legal-document';
import { Notice } from '@/components/ui-brand';
import { publicPages, type PublicPage } from '@/lib/public-pages';

type GuideSection = {
    /** Used as the address of the section, for example /how-to-use#wallet. */
    id: string;
    title: string;
    icon: LucideIcon;
    content: ReactNode;
    note?: ReactNode;
};

type GuideGroup = {
    title: string;
    sections: GuideSection[];
};

/** A button, menu or heading name exactly as it appears on screen. */
function Label({ children }: { children: ReactNode }) {
    return <b className="font-bold text-ink">{children}</b>;
}

/** A link to another part of this guide. */
function Jump({ to, children }: { to: string; children: ReactNode }) {
    return (
        <a href={`#${to}`} className="font-semibold text-brand-deep underline">
            {children}
        </a>
    );
}

function Text({ children }: { children: ReactNode }) {
    return <p className="mt-4 text-sm">{children}</p>;
}

function Subheading({ children }: { children: ReactNode }) {
    return <h4 className="mt-5 text-sm font-extrabold text-ink">{children}</h4>;
}

/** Things to do in order. */
function Steps({ items }: { items: ReactNode[] }) {
    return (
        <ol className="mt-4 grid gap-3">
            {items.map((item, index) => (
                <li key={index} className="flex gap-3 text-sm">
                    <span
                        aria-hidden
                        className="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-brand-soft text-xs font-black text-brand-deep"
                    >
                        {index + 1}
                    </span>
                    <span className="min-w-0">{item}</span>
                </li>
            ))}
        </ol>
    );
}

/** Points that have no order. */
function Bullets({ items }: { items: ReactNode[] }) {
    return (
        <ul className="mt-3 grid list-disc gap-2 pl-5 text-sm marker:text-brand-deep">
            {items.map((item, index) => (
                <li key={index}>{item}</li>
            ))}
        </ul>
    );
}

/** Words seen on screen and what each one means. */
function Meanings({ rows }: { rows: [term: string, meaning: ReactNode][] }) {
    return (
        <dl className="mt-3 divide-y rounded-xl border text-sm">
            {rows.map(([term, meaning]) => (
                <div
                    key={term}
                    className="grid gap-1 p-3 min-[561px]:grid-cols-[13rem_1fr] min-[561px]:gap-4"
                >
                    <dt className="font-bold text-ink">{term}</dt>
                    <dd className="min-w-0">{meaning}</dd>
                </div>
            ))}
        </dl>
    );
}

function EarningList({
    title,
    earns,
    items,
}: {
    title: string;
    earns: boolean;
    items: ReactNode[];
}) {
    const Icon = earns ? Check : X;

    return (
        <div
            className={`rounded-xl border p-4 ${earns ? 'bg-sky-pale' : 'bg-brand-soft/40'}`}
        >
            <h4 className="text-sm font-extrabold text-ink">{title}</h4>
            <ul className="mt-3 grid gap-2.5">
                {items.map((item, index) => (
                    <li key={index} className="flex gap-2.5 text-sm">
                        <Icon
                            className={`mt-1 size-4 shrink-0 ${earns ? 'text-success' : 'text-brand-deep'}`}
                            aria-hidden
                        />
                        <span className="min-w-0">{item}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

const earningStages: [title: string, text: string][] = [
    ['Start', 'Open Surveys and start one.'],
    ['Finish', 'Answer until the partner says you are done.'],
    ['Confirm', 'The partner tells us you completed it.'],
    ['Points', 'Points are added to your balance.'],
];

const questions: [question: string, answer: ReactNode][] = [
    [
        'Do I earn anything from Google ads?',
        'No. Google ads and other advertisements on this website give you no points and no money, whether you see them, watch them or click them. Only open an ad if it really interests you.',
    ],
    [
        'How much can I earn?',
        'There is no fixed or guaranteed amount. It depends on which surveys are available to you, whether you qualify and whether the partner confirms your completion. Do not rely on this website as an income.',
    ],
    [
        'Do I have to pay anything?',
        'This website does not charge you to create an account or to open surveys. A partner offer may have conditions of its own, so read them before you start.',
    ],
    [
        'Can I take the same survey again?',
        'Usually not. A survey leaves your list once you start it, and most surveys do not allow a second try.',
    ],
    [
        'Can I change my points into cash?',
        <>
            The website does not turn points into money automatically. See{' '}
            <Jump to="wallet">Points, wallet and money</Jump>.
        </>,
    ],
];

// Keep this text in step with the screens it describes. Several studio and survey steps depend on admin
// settings, so those are worded as things the user "may" be asked to do. A user earns only through the survey
// partners: never describe an advertisement as a source of earnings, and do not promise any amount of money.
const groups: GuideGroup[] = [
    {
        title: 'Earning with surveys',
        sections: [
            {
                id: 'earn',
                title: 'How you earn',
                icon: Coins,
                content: (
                    <>
                        <Text>
                            You earn <Label>points</Label> when a survey partner
                            confirms that you completed one of its surveys. Some
                            partners list offers as well as surveys. An offer
                            also counts only after the partner confirms it.
                        </Text>
                        <div className="mt-4 grid gap-3 min-[761px]:grid-cols-2">
                            <EarningList
                                title="Can earn points"
                                earns
                                items={[
                                    <>
                                        A survey you start on the{' '}
                                        <Label>Surveys</Label> page, once it is
                                        completed and confirmed.
                                    </>,
                                    <>
                                        A survey you start with{' '}
                                        <Label>Generate Ad</Label> under a
                                        quote. The button opens surveys. The
                                        points come from the survey, not from an
                                        advertisement.
                                    </>,
                                    'A partner offer, once all its conditions are met and the partner confirms it.',
                                ]}
                            />
                            <EarningList
                                title="Earns nothing"
                                earns={false}
                                items={[
                                    'Seeing or clicking Google ads or any other advertisement.',
                                    'Watching the short ads shown while you create a quote.',
                                    'Reading, saving, copying, sharing or creating quotes.',
                                    'Sharing the website or inviting other people.',
                                    'Opening a survey without finishing it, or being turned away because you do not match it.',
                                ]}
                            />
                        </div>
                        <Subheading>From survey to points</Subheading>
                        <ol className="mt-3 grid gap-3 min-[561px]:grid-cols-2 min-[761px]:grid-cols-4">
                            {earningStages.map(([title, text], index) => (
                                <li
                                    key={title}
                                    className="rounded-xl border p-3 text-sm"
                                >
                                    <b className="block font-extrabold text-brand-deep">
                                        {index + 1}. {title}
                                    </b>
                                    <span className="mt-1 block">{text}</span>
                                </li>
                            ))}
                        </ol>
                    </>
                ),
                note: (
                    <>
                        Points are not the same as money. Before you start, read{' '}
                        <Jump to="wallet">Points, wallet and money</Jump>.
                    </>
                ),
            },
            {
                id: 'survey-ready',
                title: 'Get ready for your first survey',
                icon: ListChecks,
                content: (
                    <>
                        <Steps
                            items={[
                                <>
                                    <Jump to="create-account">
                                        Create your account
                                    </Jump>{' '}
                                    and verify your email address.
                                </>,
                                <>
                                    Log in and open <Label>Surveys</Label>. The
                                    page is headed <Label>Earn Rewards</Label>{' '}
                                    and shows <Label>My points</Label> and{' '}
                                    <Label>Total earned</Label>.
                                </>,
                                'Look at the partner cards. Each card shows its status, so you know whether you can open it.',
                            ]}
                        />
                        <Subheading>What a card status means</Subheading>
                        <Meanings
                            rows={[
                                ['Available', 'You can open this partner.'],
                                [
                                    'Test mode — no real earnings',
                                    'The partner is being tested. You can open it, but do not expect a real reward.',
                                ],
                                [
                                    'Setup in progress',
                                    'The partner is not ready yet.',
                                ],
                                [
                                    'Awaiting provider activation',
                                    'We are waiting for the partner to switch it on.',
                                ],
                                [
                                    'Not yet available',
                                    'The partner cannot be used at the moment.',
                                ],
                                [
                                    'Temporarily unavailable',
                                    'The partner is switched off for now. Try again later.',
                                ],
                            ]}
                        />
                    </>
                ),
                note: 'The partners and surveys you can see may differ from what other people see, and they change often.',
            },
            {
                id: 'surveys',
                title: 'Take a survey step by step',
                icon: ClipboardList,
                content: (
                    <Steps
                        items={[
                            <>
                                On an available card, press{' '}
                                <Label>Open Surveys</Label>,{' '}
                                <Label>Take Surveys</Label> or{' '}
                                <Label>Explore Offers</Label>.
                            </>,
                            <>
                                Choose from the list. A survey shows its number
                                and its length, such as the minutes it takes or{' '}
                                <Label>Length not given</Label>. Some also show
                                a category or a <Label>Popular</Label> tag.
                            </>,
                            <>
                                Press <Label>Refresh</Label> to get the newest
                                list. It also updates by itself about every two
                                minutes. <Label>Get help</Label>, when shown,
                                opens the partner&apos;s help page.
                            </>,
                            <>
                                Press <Label>Start</Label>. The survey opens
                                over the whole screen.
                            </>,
                            <>
                                If the screen stays empty, press{' '}
                                <Label>Not loading? Open in a window</Label> and
                                allow pop-ups for this website if your browser
                                asks.
                            </>,
                            <>
                                Answer every question and keep going until the
                                partner&apos;s last screen. Do not press{' '}
                                <Label>Close</Label> before then.
                            </>,
                            'Wait while we check with the partner. A message tells you when your survey is confirmed. If it takes longer, you can leave and check My Earnings later.',
                        ]}
                    />
                ),
                note: 'Our survey list does not show how many points you will get. The website sets the points for a confirmed completion, and they can differ between partners and change over time. The amount recorded in My Earnings is the amount you received.',
            },
            {
                id: 'survey-status',
                title: 'After you finish: confirmation and points',
                icon: Hourglass,
                content: (
                    <>
                        <Text>
                            Reaching the end of a survey does not add points by
                            itself. The partner has to send us a confirmation.
                            This can take a few minutes, and sometimes longer.
                            Each survey you start is listed in{' '}
                            <Label>My Earnings</Label> with two labels.
                        </Text>
                        <Subheading>
                            First label: what happened to the survey
                        </Subheading>
                        <Meanings
                            rows={[
                                [
                                    'In progress',
                                    'You started it and no confirmation has arrived.',
                                ],
                                [
                                    'Waiting for confirmation',
                                    'You came back from the survey. The partner has not confirmed it yet.',
                                ],
                                [
                                    'Completed',
                                    'The partner confirmed it. Check the second label to see whether points were added.',
                                ],
                                [
                                    'Not completed',
                                    'The partner reported that it was not completed, for example because you did not match it.',
                                ],
                                [
                                    'Reversed',
                                    'The partner later withdrew its confirmation.',
                                ],
                            ]}
                        />
                        <Subheading>
                            Second label: what happened to the reward
                        </Subheading>
                        <Meanings
                            rows={[
                                ['Pending', 'Nothing has been decided yet.'],
                                ['Credited', 'The points are in your balance.'],
                                ['No points', 'This survey earned no points.'],
                                [
                                    'Reversed',
                                    'The points were taken back from your balance.',
                                ],
                            ]}
                        />
                    </>
                ),
                note: 'A partner can reverse a reward after it was added. The points are then removed from your balance, which never goes below zero.',
            },
            {
                id: 'no-points',
                title: 'When a survey gives no points',
                icon: CircleOff,
                content: (
                    <>
                        <Bullets
                            items={[
                                'The survey ended early because you did not match the people it was looking for, or it already had enough answers.',
                                'You closed it, lost your connection or left before the last screen.',
                                'The partner did not accept the answers, for example because they were rushed or did not agree with each other.',
                                'You started it in Quote Studio to unlock a quote, and the page told you it earns no points.',
                                'The partner has not confirmed it yet.',
                            ]}
                        />
                        <Subheading>If points are missing</Subheading>
                        <Steps
                            items={[
                                'Wait a while. Confirmation is not always immediate.',
                                <>
                                    Open <Label>My Earnings</Label>, find the
                                    survey and read both labels.
                                </>,
                                'If you think the result is wrong, contact support with the partner name, the survey number and the time you started it.',
                            ]}
                        />
                    </>
                ),
                note: 'Points can only be added after the survey partner confirms a completion.',
            },
            {
                id: 'survey-tips',
                title: 'Tips to qualify more often and stay safe',
                icon: ShieldCheck,
                content: (
                    <>
                        <Subheading>Give yourself a better chance</Subheading>
                        <Bullets
                            items={[
                                'Answer honestly, and give the same details about yourself (such as age, place and work) every time.',
                                'Read each question and take your time. Partners often reject answers that look rushed or random.',
                                'Check the length first, and start only when you have time to finish.',
                                'Use your own single account. Avoid a VPN or proxy, because survey partners often refuse rewards when one is used.',
                                'Look again later if the list is empty. New surveys can appear at any time.',
                            ]}
                        />
                        <Subheading>Protect yourself</Subheading>
                        <Bullets
                            items={[
                                'Never type a password, PIN, full card number or one-time code into a survey.',
                                'An offer may ask you to sign up, install an app or buy something. Read the conditions first. Spending money is your own choice, and a reward is not certain.',
                                'Do not trust anyone who promises guaranteed earnings or asks you for a fee to release money.',
                            ]}
                        />
                    </>
                ),
            },
            {
                id: 'earnings',
                title: 'Check your earnings',
                icon: CircleDollarSign,
                content: (
                    <Steps
                        items={[
                            <>
                                Open <Label>My Earnings</Label> (under{' '}
                                <Label>More</Label> on a phone).
                            </>,
                            <>
                                <Label>Points balance</Label> is what you have
                                now. <Label>Total points earned</Label> counts
                                everything that has been credited to you.
                            </>,
                            <>
                                <Label>My earning history</Label> shows the
                                partner, survey number, start and completion
                                times, both labels and the points.
                            </>,
                            <>
                                Use the buttons above the history to show one
                                partner at a time, and <Label>Previous</Label>{' '}
                                or <Label>Next</Label> to move between pages.
                            </>,
                        ]}
                    />
                ),
                note: 'This page counts points only. It does not show an estimate of money.',
            },
            {
                id: 'wallet',
                title: 'Points, wallet and money',
                icon: Wallet,
                content: (
                    <>
                        <Text>
                            Points and money are kept separately. Your points
                            are on <Label>Surveys</Label> and{' '}
                            <Label>My Earnings</Label>. Money, if any, is on{' '}
                            <Label>My Wallet</Label>.
                        </Text>
                        <Meanings
                            rows={[
                                [
                                    'Points',
                                    'What a confirmed survey gives you.',
                                ],
                                [
                                    'Pending earnings',
                                    'Money that is not settled. It cannot be withdrawn. An entry marked SANDBOX is a test amount.',
                                ],
                                [
                                    'Available balance',
                                    'Verified money. This is the only amount you can ask to withdraw.',
                                ],
                                [
                                    'Account activity',
                                    'Your wallet transactions, when there are any.',
                                ],
                            ]}
                        />
                        <Subheading>Please understand</Subheading>
                        <Bullets
                            items={[
                                'The website does not turn points into money automatically, and no money value for a point has been published.',
                                'So completing surveys does not by itself add money to your available balance.',
                                <>
                                    The <Label>Revenue share</Label> box on the
                                    wallet page describes a test rule that is
                                    not final. It is not a promise of payment.
                                </>,
                            ]}
                        />
                    </>
                ),
                note: 'Completing activities does not guarantee money in your wallet. Only eligible, verified earnings can appear there.',
            },
            {
                id: 'withdrawals',
                title: 'Request a withdrawal',
                icon: ArrowLeftRight,
                content: (
                    <>
                        <Steps
                            items={[
                                <>
                                    Check your <Label>Available balance</Label>{' '}
                                    on <Label>My Wallet</Label>. If it is zero,
                                    there is nothing to withdraw yet.
                                </>,
                                <>
                                    Open <Label>Withdrawals</Label>.
                                </>,
                                <>
                                    Enter the amount <Label>in cents</Label>{' '}
                                    (for example, 500 means $5.00). It must not
                                    be more than your available balance.
                                </>,
                                <>
                                    Add a short destination label, then press{' '}
                                    <Label>Request withdrawal</Label>. Do not
                                    type a password, PIN or full card number.
                                </>,
                                <>
                                    Follow the status under{' '}
                                    <Label>Your transfer history</Label>.
                                </>,
                            ]}
                        />
                        <Subheading>What a request status means</Subheading>
                        <Meanings
                            rows={[
                                ['pending', 'Waiting to be reviewed.'],
                                [
                                    'approved',
                                    'Accepted, but not yet marked as sent.',
                                ],
                                ['paid', 'Marked as sent.'],
                                [
                                    'rejected',
                                    'Declined. The reserved amount returns to your available balance.',
                                ],
                            ]}
                        />
                    </>
                ),
                note: 'Every request is reviewed manually. Sending a request does not send money. Payment methods, minimum amount and timing have not been confirmed.',
            },
            {
                id: 'earning-questions',
                title: 'Common questions about earning',
                icon: MessagesSquare,
                content: (
                    <div className="mt-4 divide-y rounded-xl border">
                        {questions.map(([question, answer]) => (
                            <details key={question} className="p-3 text-sm">
                                <summary className="cursor-pointer font-bold text-ink">
                                    {question}
                                </summary>
                                <p className="mt-2">{answer}</p>
                            </details>
                        ))}
                    </div>
                ),
            },
        ],
    },
    {
        title: 'Using the website',
        sections: [
            {
                id: 'create-account',
                title: 'Create your account',
                icon: UserPlus,
                content: (
                    <Steps
                        items={[
                            <>
                                Open the <Label>Create account</Label> tab on
                                the sign-in screen.
                            </>,
                            <>
                                Enter your full name, email address and a
                                password, type the password again, then press{' '}
                                <Label>Create account</Label>.
                            </>,
                            <>
                                We email you a 6-digit code. Enter it and press{' '}
                                <Label>Verify email</Label>.
                            </>,
                            <>
                                If the email does not arrive, check your spam
                                folder or press <Label>Resend code</Label>.
                            </>,
                        ]}
                    />
                ),
                note: 'If the page says new accounts cannot be created, registration is closed for now. Please check back later.',
            },
            {
                id: 'log-in',
                title: 'Log in',
                icon: LogIn,
                content: (
                    <Steps
                        items={[
                            <>
                                Enter your email and password, then press{' '}
                                <Label>Log in</Label>. Tick{' '}
                                <Label>Keep me signed in</Label> only on your
                                own device.
                            </>,
                            'If you have added a passkey, you can use the fingerprint button next to Log in instead.',
                            'If two-factor authentication is on, enter the 6-digit code from your authenticator app, or one of your recovery codes.',
                            <>
                                Forgot your password? Press{' '}
                                <Label>Forgot password?</Label>, enter your
                                email, type the 6-digit code we send, then
                                choose a new password.
                            </>,
                        ]}
                    />
                ),
            },
            {
                id: 'navigation',
                title: 'Find your way around',
                icon: Compass,
                content: (
                    <Steps
                        items={[
                            <>
                                On a computer, use the menu on the left:{' '}
                                <Label>Inspiration Feed</Label>,{' '}
                                <Label>Quote Studio</Label>,{' '}
                                <Label>Surveys</Label>, <Label>My Wallet</Label>
                                , <Label>My Earnings</Label>,{' '}
                                <Label>Saved Quotes</Label> and{' '}
                                <Label>Withdrawals</Label>.
                            </>,
                            <>
                                On a phone, use the bar at the bottom:{' '}
                                <Label>Feed</Label>, <Label>Create</Label>,{' '}
                                <Label>Surveys</Label> and <Label>Saved</Label>.
                                Tap <Label>More</Label> for your wallet,
                                earnings, withdrawals, sharing, profile and
                                security.
                            </>,
                            <>
                                Press your name at the top of the screen to open{' '}
                                <Label>Profile</Label> or{' '}
                                <Label>Security</Label>, or to{' '}
                                <Label>Log out</Label>.
                            </>,
                        ]}
                    />
                ),
            },
            {
                id: 'feed',
                title: 'Read the Inspiration Feed',
                icon: House,
                content: (
                    <Steps
                        items={[
                            'The feed shows published quotes. Use the category buttons above them to see one topic at a time.',
                            <>
                                Press <Label>Save</Label> to keep a quote,{' '}
                                <Label>Copy</Label> to copy its text, or{' '}
                                <Label>Share</Label> to send it to someone.
                            </>,
                            <>
                                Press <Label>Generate Ad</Label> under a quote
                                to open the survey window. You stay on the same
                                page.
                            </>,
                            'Your points balance is shown above the quotes.',
                        ]}
                    />
                ),
                note: 'Points are added only after the survey provider confirms a completed survey. This can take a few minutes.',
            },
            {
                id: 'create-quote',
                title: 'Create your own quote',
                icon: PenLine,
                content: (
                    <Steps
                        items={[
                            <>
                                Open <Label>Quote Studio</Label> (
                                <Label>Create</Label> on a phone). Read the
                                message at the top: it tells you what you will
                                be asked to do.
                            </>,
                            <>
                                Choose an inspiration category and press{' '}
                                <Label>Create quote</Label>.
                            </>,
                            'Follow the steps on screen. You may be asked to watch a short ad, complete a survey, and watch a second ad.',
                            <>
                                If you close an ad or press{' '}
                                <Label>Not now</Label>, the next step may stay
                                locked. Press <Label>Try again</Label> when you
                                are ready.
                            </>,
                            <>
                                If you finished a survey and the page has not
                                moved on, press{' '}
                                <Label>I finished a survey: check again</Label>.
                            </>,
                            <>
                                Your quote is either published to the feed
                                straight away or waits for you to press{' '}
                                <Label>Publish</Label>. Some quotes may need a
                                review first.
                            </>,
                            <>
                                Find your approved and published quotes under{' '}
                                <Label>Your quotes</Label>, where you can copy,
                                share, publish or view them.
                            </>,
                        ]}
                    />
                ),
                note: 'Watching these ads earns nothing. A survey completed to create a quote may unlock the quote without earning points. The page tells you when this is the case.',
            },
            {
                id: 'share',
                title: 'Share quotes and the website',
                icon: Share2,
                content: (
                    <Steps
                        items={[
                            <>
                                Press <Label>Share</Label> on a quote, then
                                choose Facebook, X, WhatsApp, LinkedIn or
                                Telegram, or copy the quote or its link.
                            </>,
                            'A shared link shows a preview card with the quote. Publish your quote first, because unpublished quotes stay private.',
                            <>
                                To invite someone to the website, use{' '}
                                <Label>Share website</Label> in the menu (under{' '}
                                <Label>More</Label> on a phone).
                            </>,
                        ]}
                    />
                ),
                note: 'Sharing is optional and does not earn points.',
            },
            {
                id: 'saved',
                title: 'Keep your favourite quotes',
                icon: Bookmark,
                content: (
                    <Steps
                        items={[
                            <>
                                Press <Label>Save</Label> on a quote in the
                                feed. The button changes to <Label>Saved</Label>
                                .
                            </>,
                            <>
                                Open <Label>Saved Quotes</Label> to read your
                                saved quotes again or share them.
                            </>,
                        ]}
                    />
                ),
            },
            {
                id: 'account',
                title: 'Manage your account',
                icon: UserRound,
                content: (
                    <Steps
                        items={[
                            <>
                                On <Label>Profile</Label>, add a photo (PNG, JPG
                                or WebP, up to 2 MB) and update your name.
                            </>,
                            'To change your email, enter the new address and your current password, then confirm the code sent to the new address. Your old email stays active until then.',
                            <>
                                On <Label>Security</Label>, change your password
                                and, when offered, set up two-factor
                                authentication or a passkey. You may be asked to
                                confirm it is you first.
                            </>,
                            <>
                                To remove your account, press{' '}
                                <Label>Delete my account</Label> at the bottom
                                of your profile, when it is shown. This cannot
                                be undone.
                            </>,
                        ]}
                    />
                ),
            },
        ],
    },
];

const moreReading: [page: PublicPage, about: string][] = [
    [publicPages.howItWorks, 'The whole journey in nine steps, readable without an account.'],
    [publicPages.rewards, 'How rewards are verified, wallet statuses and withdrawals.'],
    [publicPages.advertising, 'How ordinary advertisements differ from provider-verified rewards.'],
    [publicPages.faq, 'Short answers to common questions.'],
    [publicPages.privacy, 'What we collect, how it is used and how to make a request.'],
    [publicPages.terms, 'The rules for accounts, content, rewards and withdrawals.'],
    [publicPages.cookies, 'Cookies, advertising and your choices.'],
    [publicPages.guidelines, 'What is and is not allowed when you create and share.'],
    [publicPages.about, 'What Proceeds With Positivity is.'],
    [publicPages.contact, 'Support, reward questions and privacy requests.'],
];

const sectionCount = groups.reduce(
    (total, group) => total + group.sections.length,
    0,
);

export default function HowToUse() {
    const { site } = usePage().props;
    const showAd = useBetweenAds('help_between', sectionCount);

    return (
        <LegalDocument title="How to Use" framed={false}>
            <p>
                {site.name} is a place to read and create encouraging
                AI-generated quotes, and to earn points by completing partner
                surveys. This guide explains how earning works and how to use
                each part of the website.
            </p>

            <div className="mt-5">
                <Notice>
                    <span className="flex gap-2.5 text-sm">
                        <BadgeCheck
                            className="mt-0.5 size-5 shrink-0 text-brand-deep"
                            aria-hidden
                        />
                        <span>
                            <Label>
                                Our survey partners are the only way to earn
                                here.
                            </Label>{' '}
                            Google ads and other advertisements do not pay you
                            anything. <Jump to="earn">See how you earn</Jump>.
                        </span>
                    </span>
                </Notice>
            </div>

            <nav
                aria-label="On this page"
                className="mt-4 rounded-2xl border bg-white p-5"
            >
                {groups.map((group) => (
                    <div key={group.title} className="mt-4 first:mt-0">
                        <p className="text-xs font-black tracking-[1.7px] text-ink uppercase">
                            {group.title}
                        </p>
                        <ul className="mt-3 grid gap-1 min-[561px]:grid-cols-2">
                            {group.sections.map(({ id, title, icon: Icon }) => (
                                <li key={id}>
                                    <a
                                        href={`#${id}`}
                                        className="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm font-bold text-ink transition-colors hover:bg-brand-soft hover:text-brand-deep"
                                    >
                                        <Icon
                                            className="size-4 shrink-0 text-brand-deep"
                                            aria-hidden
                                        />
                                        {title}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </nav>

            {groups.map((group, groupIndex) => {
                // Ads are spaced by the section's place on the whole page, not within its group.
                const before = groups
                    .slice(0, groupIndex)
                    .reduce((total, item) => total + item.sections.length, 0);

                return (
                    <Fragment key={group.title}>
                        <h2 className="mt-10 text-2xl font-black text-ink">
                            {group.title}
                        </h2>
                        {group.sections.map(
                            (
                                { id, title, icon: Icon, content, note },
                                position,
                            ) => (
                                <Fragment key={id}>
                                    <section
                                        id={id}
                                        aria-labelledby={`${id}-title`}
                                        className="mt-4 scroll-mt-4 rounded-2xl border bg-white p-5 min-[561px]:p-7"
                                    >
                                        <div className="flex items-center gap-3">
                                            <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-pale text-brand-deep">
                                                <Icon
                                                    className="size-5"
                                                    aria-hidden
                                                />
                                            </span>
                                            <h3
                                                id={`${id}-title`}
                                                className="text-lg leading-tight font-extrabold text-ink"
                                            >
                                                {title}
                                            </h3>
                                        </div>

                                        {content}

                                        {note ? (
                                            <div className="mt-4">
                                                <Notice>{note}</Notice>
                                            </div>
                                        ) : null}
                                    </section>
                                    {showAd(before + position) ? (
                                        <DisplayAdSlot location="help_between" />
                                    ) : null}
                                </Fragment>
                            ),
                        )}
                    </Fragment>
                );
            })}

            <h2 className="mt-10 text-2xl font-black text-ink">
                Policies and more information
            </h2>
            <section
                aria-label="Policies and more information"
                className="mt-4 rounded-2xl border bg-white p-5 min-[561px]:p-7"
            >
                <ul className="grid gap-x-6 gap-y-3 min-[561px]:grid-cols-2">
                    {moreReading.map(([page, about]) => (
                        <li key={page.href} className="text-sm">
                            <Link
                                href={page.href}
                                className="font-bold text-brand-deep underline underline-offset-4"
                            >
                                {page.title}
                            </Link>
                            <span className="block text-xs text-muted-ink">
                                {about}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            {site.contact.support_email ? (
                <p className="mt-6 text-sm">
                    Need more help? Write to{' '}
                    <a
                        className="font-semibold break-all text-brand-deep underline"
                        href={`mailto:${site.contact.support_email}`}
                    >
                        {site.contact.support_email}
                    </a>
                    .
                </p>
            ) : null}
        </LegalDocument>
    );
}
