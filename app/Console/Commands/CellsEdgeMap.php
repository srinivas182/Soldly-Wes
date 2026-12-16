<?php

namespace App\Console\Commands;

use App\Domain\Cells\Cell;
use App\Domain\Cells\Directory;
use Illuminate\Console\Command;

/**
 * Prints the Caddy snippet that sends visitors with a cell cookie to their cell (Sprint 49.3).
 * deploy-cell.sh writes it to cells.caddy on each edge node.
 */
class CellsEdgeMap extends Command
{
    protected $signature = 'soldly:cells:edge-map';

    protected $description = 'Print the edge routing map for every cell';

    public function handle(Directory $directory): int
    {
        $lines = ['# Made by soldly:cells:edge-map. Do not edit by hand.', 'map {http.request.cookie.soldly_cell} {cell_upstream} {', "\tdefault app:8000"];
        foreach (array_keys($directory->cells()) as $id) {
            if ((string) $id === Cell::id()) {
                continue; // this cell's own visitors stay on this node
            }
            $url = $directory->internalUrl((string) $id);
            $host = $url === null ? null : parse_url($url, PHP_URL_HOST);
            $port = $url === null ? null : (parse_url($url, PHP_URL_PORT) ?? 8080);
            if (is_string($host) && preg_match('/^[a-z0-9.-]+$/i', $host) === 1 && preg_match('/^[1-9][0-9]{0,3}$/', (string) $id) === 1) {
                $lines[] = "\t{$id} {$host}:{$port}";
            }
        }
        $lines[] = '}';
        $this->line(implode("\n", $lines));

        return self::SUCCESS;
    }
}
