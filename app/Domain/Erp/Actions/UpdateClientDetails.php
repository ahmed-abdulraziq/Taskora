<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Erp\Support\LegalDetails;

/**
 * A client's registered details and payment terms. Documents already
 * issued keep the details they were issued with.
 */
class UpdateClientDetails
{
    /**
     * @param  array<string, mixed>  $data  legal, payment_days
     */
    public function handle(Client $client, array $data): Client
    {
        $client->forceFill([
            'legal' => array_key_exists('legal', $data) ? LegalDetails::clean((array) $data['legal']) : $client->legal,
            'payment_days' => array_key_exists('payment_days', $data) ? $data['payment_days'] : $client->payment_days,
        ])->save();

        return $client;
    }
}
