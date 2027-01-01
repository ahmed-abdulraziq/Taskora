import { Head } from '@inertiajs/react';
import { MarketFrame } from '@/components/market/frame';
import { OfferView } from '@/components/market/offer-view';
import {
    accept,
    cancel,
    deliver,
    destroy,
    file,
    message,
    received,
    review,
} from '@/routes/freelance/offers';
import type { OfferPageProps } from '@/types';

/** An offer, as the freelancer who sent it sees it. */
export default function FreelanceOffer(page: OfferPageProps) {
    const ids = { offer: page.offer.id };

    return (
        <>
            <Head title={page.project.title} />
            <MarketFrame>
                <h1 className="text-2xl font-semibold text-balance" dir="auto">
                    {page.project.title}
                </h1>
                <OfferView
                    page={page}
                    urls={{
                        message: message.url(ids),
                        cancel: cancel.url(ids),
                        payment: received.url(ids),
                        review: review.url(ids),
                        accept: accept.url(ids),
                        deliver: deliver.url(ids),
                        withdraw: destroy.url(ids),
                        file: (kind, id) =>
                            file.url({ ...ids, kind, upload: id }),
                    }}
                />
            </MarketFrame>
        </>
    );
}
