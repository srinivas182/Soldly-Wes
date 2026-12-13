<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;
use App\Domain\Syndication\Reaxml\ReaxmlExporter;
use FTP\Connection;

/**
 * Portals that take REAXML files by FTP (Homely, view.com.au, REIWA and most of the directory).
 * The file is uploaded to the portal's folder for the agency; the portal loads it on its next run
 * and does not report back, so a successful upload counts as live.
 */
class ReaxmlFtpConnector implements PortalConnector
{
    /** @var (callable(array<string, mixed>, string, string): void)|null */
    private $uploader = null;

    public function __construct(private readonly ReaxmlExporter $reaxml) {}

    public function configured(): bool
    {
        return true;
    }

    /**
     * Replace the FTP upload (tests).
     *
     * @param  callable(array<string, mixed>, string, string): void  $uploader
     */
    public function useUploader(callable $uploader): void
    {
        $this->uploader = $uploader;
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        $settings = array_merge((array) ($portal->settings['ftp'] ?? []), (array) ($account->settings['ftp'] ?? []));
        if (($settings['host'] ?? '') === '') {
            return DeliveryResult::rejected("{$portal->name} has no upload details yet. Add them on the Portals page, or use the feed address.");
        }
        $xml = $this->reaxml->document([$listing], $account->portal_agency_id, $account->agency_id);
        $name = 'soldly-'.ReaxmlExporter::uniqueId($listing).'-'.now()->format('YmdHis').'.xml';

        ($this->uploader ?? $this->upload(...))($settings, $name, $xml);

        return in_array($listing->status->value, ['active', 'under_offer', 'sold', 'leased'], true)
            ? DeliveryResult::live(null, null, "Uploaded {$name}.")
            : DeliveryResult::removed();
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        return null; // FTP portals do not report back
    }

    /**
     * @param  array<string, mixed>  $settings
     *
     * @throws PortalUnavailable
     */
    private function upload(array $settings, string $name, string $xml): void
    {
        $host = (string) $settings['host'];
        $port = (int) ($settings['port'] ?? 21);
        $conn = ($settings['tls'] ?? true) ? @ftp_ssl_connect($host, $port, 20) : @ftp_connect($host, $port, 20);
        if (! $conn instanceof Connection) {
            throw new PortalUnavailable("Could not connect to {$host}.");
        }
        try {
            if (! @ftp_login($conn, (string) ($settings['username'] ?? ''), (string) ($settings['password'] ?? ''))) {
                throw new PortalUnavailable("The portal refused the FTP login for {$host}.");
            }
            ftp_pasv($conn, true);
            $stream = fopen('php://temp', 'r+');
            if ($stream === false) {
                throw new PortalUnavailable('Could not prepare the upload.');
            }
            fwrite($stream, $xml);
            rewind($stream);
            $path = rtrim((string) ($settings['directory'] ?? ''), '/');
            if (! @ftp_fput($conn, ($path !== '' ? $path.'/' : '').$name, $stream, FTP_BINARY)) {
                throw new PortalUnavailable("The upload to {$host} failed.");
            }
        } finally {
            ftp_close($conn);
        }
    }
}
