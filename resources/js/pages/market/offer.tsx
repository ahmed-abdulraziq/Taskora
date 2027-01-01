import { Head, setLayoutProps } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ErpPage } from '@/components/erp/bits';
import { OfferView } from '@/components/market/offer-view';
import { index, show as showProject } from '@/routes/market';
import {
    cancel,
    decline,
    file,
    message,
    paid,
    propose,
    respond,
    review,
    show,
} from '@/routes/market/offers';
import type { OfferPageProps } from '@/types';

/** An offer, as the company that posted the work sees it. */
export default function MarketOffer(page: OfferPageProps) {
    const { t } = useTranslation();
    const { offer, project } = page;
    const ids = { marketProject: project.id, offer: offer.id };

    setLayoutProps({
        breadcrumbs: [
            { title: t('market.title'), href: index() },
            {
                title: project.title,
                href: showProject({ marketProject: project.id }),
            },
            { title: offer.freelancer.name, href: show(ids) },
        ],
    });

    return (
        <>
            <Head title={offer.freelancer.name} />
            <ErpPage title={project.title}>
                <OfferView
                    page={page}
                    urls={{
                        message: message.url(ids),
                        cancel: cancel.url(ids),
                        payment: paid.url(ids),
                        review: review.url(ids),
                        propose: propose.url(ids),
                        respond: respond.url(ids),
                        decline: decline.url(ids),
                        file: (kind, id) =>
                            file.url({ ...ids, kind, upload: id }),
                    }}
                />
            </ErpPage>
        </>
    );
}
