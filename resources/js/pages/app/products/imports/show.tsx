import { ImportMapping } from '@/components/app/products/import-mapping';
import { ImportErrors, ImportSample } from '@/components/app/products/import-result';
import { IMPORT_TONES, type ImportDetail, type ImportField } from '@/components/app/products/import-types';
import { ShopPicker, type Shop } from '@/components/app/products/shop-picker';
import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SectionCard } from '@/components/shared/section-card';
import { StatCard, StatGrid } from '@/components/shared/stat-card';
import { StatusBadge } from '@/components/shared/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatNumber } from '@/lib/country';
import { relativeTime } from '@/lib/relative-time';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, CirclePlus, FileSpreadsheet, Package, RefreshCw, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';

export default function ProductImportShow({ import: detail, fields, shops = [] }: { import: ImportDetail; fields: ImportField[]; shops?: Shop[] }) {
    const [shopIds, setShopIds] = useState<string[] | null>(detail.shopIds);
    const errors = usePage().props.errors as Partial<Record<string, string>>;
    const shopError = errors.shop_ids ?? Object.entries(errors).find(([key]) => key.startsWith('shop_ids.'))?.[1];
    const chosen =
        shopIds === null
            ? 'every shop'
            : shops
                  .filter((shop) => shopIds.includes(shop.id))
                  .map((shop) => shop.name)
                  .join(', ') || 'no shop';
    const applying = detail.status === 'queued' || detail.status === 'running';
    const done = detail.status === 'completed' || detail.status === 'failed';

    useEffect(() => {
        if (!applying) return;
        const timer = window.setInterval(() => router.reload({ only: ['import'] }), 2000);
        return () => window.clearInterval(timer);
    }, [applying]);

    const percent = detail.validRows > 0 ? Math.min(100, Math.round((detail.processedRows / Math.max(detail.totalRows, 1)) * 100)) : 0;

    return (
        <AppLayout>
            <Head title={`Import ${detail.fileName}`} />
            <div className="mx-auto grid w-full max-w-5xl gap-6">
                <PageHeader
                    title={detail.fileName}
                    status={<StatusBadge status={detail.status} label={detail.statusLabel} tone={IMPORT_TONES[detail.status]} />}
                    description={`${formatNumber(detail.totalRows || 0)} rows · uploaded ${detail.createdAt ? relativeTime(detail.createdAt) : ''}${detail.by ? ` by ${detail.by}` : ''}`}
                    back={{ href: route('app.products.imports.index'), label: 'Imports' }}
                />

                {detail.status === 'uploaded' && <ImportMapping key={detail.previewedAt ?? 'new'} detail={detail} fields={fields} />}

                {detail.status === 'uploaded' && detail.preview && (
                    <>
                        <StatGrid>
                            <StatCard label="Rows" value={formatNumber(detail.totalRows)} hint="In the file" icon={FileSpreadsheet} tone="neutral" />
                            <StatCard
                                label="New products"
                                value={formatNumber(detail.preview.new)}
                                hint="Will be added"
                                icon={CirclePlus}
                                tone="success"
                            />
                            <StatCard
                                label="Updates"
                                value={formatNumber(detail.preview.update)}
                                hint="Found by barcode or code"
                                icon={RefreshCw}
                                tone="primary"
                            />
                            <StatCard
                                label="Rows with problems"
                                value={formatNumber(detail.errorRows)}
                                hint={detail.errorRows > 0 ? 'Left out of the import' : 'None'}
                                icon={CircleAlert}
                                tone={detail.errorRows > 0 ? 'warning' : 'success'}
                            />
                        </StatGrid>

                        {shops.length > 1 && (
                            <SectionCard
                                title="Which shops sell the new products"
                                description="Only those tills get the new products. A product already in your list is not changed for your other shops: the shops ticked are added to it, and a different price in the file becomes their own shop price."
                            >
                                <ShopPicker id="import-shops" shops={shops} value={shopIds} onChange={setShopIds} error={shopError} />
                            </SectionCard>
                        )}

                        <div className="flex flex-wrap items-center justify-end gap-3">
                            <p className="text-muted-foreground mr-auto text-sm">
                                New departments and categories named in the file are created. Every till gets the changes at its next sync.
                            </p>
                            <ConfirmDialog
                                trigger={
                                    <Button disabled={detail.validRows === 0 || shopIds?.length === 0}>
                                        <Upload />
                                        Import {formatNumber(detail.validRows)} {detail.validRows === 1 ? 'row' : 'rows'}
                                    </Button>
                                }
                                title={`Import ${formatNumber(detail.validRows)} rows?`}
                                description={`${formatNumber(detail.preview.new)} new products are added${shops.length > 1 ? ` for ${chosen}` : ''}. ${shopIds === null ? `${formatNumber(detail.preview.update)} are updated for every shop.` : `${formatNumber(detail.preview.update)} already in your list are added to ${chosen}, with the file's price as their own; nothing else about them changes.`} ${detail.errorRows > 0 ? `${formatNumber(detail.errorRows)} rows with problems are left out.` : ''}`}
                                confirmLabel="Start import"
                                onConfirm={() =>
                                    new Promise((resolve) =>
                                        router.post(
                                            route('app.products.imports.apply', detail.id),
                                            { every: shopIds === null, shop_ids: shopIds ?? [] },
                                            { preserveScroll: true, onFinish: resolve },
                                        ),
                                    )
                                }
                            />
                        </div>

                        <ImportSample detail={detail} />
                        <ImportErrors detail={detail} title="Rows with problems" />
                    </>
                )}

                {applying && (
                    <SectionCard title="Importing" description="This carries on if you leave the page.">
                        <div className="grid gap-2">
                            <div
                                className="bg-muted h-2 overflow-hidden rounded-full"
                                role="progressbar"
                                aria-valuenow={percent}
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-label="Import progress"
                            >
                                <div className="bg-primary h-full rounded-full transition-all" style={{ width: `${percent}%` }} />
                            </div>
                            <p className="text-muted-foreground text-sm tabular-nums">
                                {formatNumber(detail.processedRows)} of {formatNumber(detail.totalRows)} rows · {percent}%
                            </p>
                        </div>
                    </SectionCard>
                )}

                {done && (
                    <>
                        {detail.status === 'failed' ? (
                            <Alert variant="destructive">
                                <CircleAlert />
                                <AlertTitle>The import stopped</AlertTitle>
                                <AlertDescription>
                                    {formatNumber(detail.processedRows)} rows were handled before it stopped. Upload the file again to finish: rows
                                    already imported are not added twice.
                                </AlertDescription>
                            </Alert>
                        ) : (
                            <Alert variant="success">
                                <CircleCheck />
                                <AlertTitle>Import finished {detail.finishedAt ? relativeTime(detail.finishedAt) : ''}</AlertTitle>
                                <AlertDescription>Your tills get the changes at their next sync.</AlertDescription>
                            </Alert>
                        )}
                        <StatGrid>
                            <StatCard label="Added" value={formatNumber(detail.created)} hint="New products" icon={CirclePlus} tone="success" />
                            <StatCard label="Updated" value={formatNumber(detail.updated)} hint="Changed products" icon={RefreshCw} tone="primary" />
                            <StatCard
                                label="Unchanged"
                                value={formatNumber(detail.unchanged)}
                                hint="Already up to date"
                                icon={Package}
                                tone="neutral"
                            />
                            <StatCard
                                label="Not imported"
                                value={formatNumber(detail.failed)}
                                hint="See the list below"
                                icon={CircleAlert}
                                tone={detail.failed > 0 ? 'warning' : 'success'}
                            />
                        </StatGrid>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button variant="outline" asChild>
                                <Link href={route('app.products.imports.index')}>Import another file</Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('app.products.index')}>View products</Link>
                            </Button>
                        </div>
                        <ImportErrors detail={detail} title="Rows not imported" />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
