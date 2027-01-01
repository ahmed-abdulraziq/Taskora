<?php

namespace App\Domain\Market\Support;

use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Market\Models\MarketDelivery;
use App\Domain\Market\Models\MarketMessage;
use App\Domain\Market\Models\MarketOffer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A file sent on an offer, for its two sides only.
 */
class OfferFiles
{
    public static function response(MarketOffer $offer, string $kind, int $id, PrivateUploads $uploads): StreamedResponse
    {
        $of = $kind === 'deliveries'
            ? MarketDelivery::query()->whereHas('agreement', fn ($q) => $q->where('market_offer_id', $offer->id))->findOrFail($id)
            : MarketMessage::query()->where('market_offer_id', $offer->id)->findOrFail($id);

        return $uploads->response($of->file_disk, $of->file_path, (string) $of->file_name, $of->file_mime);
    }
}
