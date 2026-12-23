import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Mail, PackageOpen, Phone } from 'lucide-react';

/** The returns address as an address block. */
export function ReturnsAddress({ className }: { className?: string }) {
    const { company } = usePage<SharedData>().props;

    return (
        <address className={cn('text-sm leading-relaxed not-italic', className)}>
            {company.returnsAddress.map((line) => (
                <span key={line} className="block">
                    {line}
                </span>
            ))}
        </address>
    );
}

/** Sprint 25i · Returns and contact card for the help center and the Books page. */
export default function ReturnsCard({ className }: { className?: string }) {
    const { company } = usePage<SharedData>().props;

    return (
        <Card className={className}>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <PackageOpen className="size-4 text-[#990000]" aria-hidden /> {__('Returns')}
                </CardTitle>
                <CardDescription>
                    {__('Send Books and Billy Isaac clothing returns to this address. Include your order number inside the parcel.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-3">
                <ReturnsAddress />
                {(company.supportEmail || company.supportPhone) && (
                    <div className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        {company.supportEmail && (
                            <a href={`mailto:${company.supportEmail}`} className="inline-flex items-center gap-1.5 underline underline-offset-4">
                                <Mail className="size-3.5" aria-hidden /> {company.supportEmail}
                            </a>
                        )}
                        {company.supportPhone && (
                            <a
                                href={`tel:${company.supportPhone.replace(/[^0-9+]/g, '')}`}
                                className="inline-flex items-center gap-1.5 underline underline-offset-4"
                            >
                                <Phone className="size-3.5" aria-hidden /> {company.supportPhone}
                            </a>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
