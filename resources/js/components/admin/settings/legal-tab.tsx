import { Link } from '@inertiajs/react';
import { FileText, Pencil } from 'lucide-react';
import { AdminNotice, AdminSectionCard, StatusBadge } from '@/components/admin/admin-page';
import { Button } from '@/components/ui/button';

export type LegalDocumentRow = {
    slug: string;
    title: string;
    is_custom: boolean;
    updated_at: string | null;
    updated_by: string | null;
};

export function LegalTab({ documents }: { documents: LegalDocumentRow[] }) {
    return (
        <div className="grid gap-4">
            <AdminNotice tone="warn">
                Each page shows the built-in text until you publish your own version. The built-in text has not been
                reviewed by a lawyer and states only what is confirmed. Keep it true to how the site really behaves, and
                review it whenever a feature, provider or payout method changes.
            </AdminNotice>
            <AdminSectionCard
                title="Legal pages"
                description="The public information pages. They are readable without logging in and linked from the sign-in screens, the public footer, the app menu and How to Use."
            >
                <ul className="grid gap-3">
                    {documents.map((document) => (
                        <li
                            key={document.slug}
                            className="flex flex-col gap-3 rounded-2xl border border-[#d4e7ed] bg-[#f8fbfe] p-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="flex items-start gap-3">
                                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-[#e7f7ff] text-[#0f6f8f]">
                                    <FileText className="size-4" />
                                </span>
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-semibold text-[#0a1018]">{document.title}</p>
                                        <StatusBadge
                                            value={document.is_custom ? 'published' : 'draft'}
                                            label={document.is_custom ? 'custom text' : 'built-in text'}
                                        />
                                    </div>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        /{document.slug}
                                        {document.is_custom && document.updated_at
                                            ? ` · updated ${new Date(document.updated_at).toLocaleString()}${document.updated_by ? ` by ${document.updated_by}` : ''}`
                                            : ''}
                                    </p>
                                </div>
                            </div>
                            <Button asChild className="bg-[#ed2948] text-white hover:bg-[#d61f3d]">
                                <Link href={`/admin/settings/legal/${document.slug}`}>
                                    <Pencil className="size-4" />
                                    Edit page
                                </Link>
                            </Button>
                        </li>
                    ))}
                </ul>
            </AdminSectionCard>
        </div>
    );
}
