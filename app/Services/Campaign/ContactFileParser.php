<?php

namespace App\Services\Campaign;

use Illuminate\Http\UploadedFile;
use SimpleXMLElement;

class ContactFileParser
{
    /**
     * Parse CSV/TXT or XLSX contact files into normalized rows.
     *
     * @return array{
     *     contacts: array<int, array{phone_number: string, name: ?string, context: ?string, custom_columns: array<string, mixed>}>,
     *     errors: array<int, array{row: int, phone_number: string, reason: string}>,
     *     duplicates_removed: int
     * }
     */
    public function parse(UploadedFile $file, int $maxContacts): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $rawRows = match ($extension) {
            'csv', 'txt' => $this->readCsv($file->getRealPath()),
            'xlsx' => $this->readXlsx($file->getRealPath()),
            default => throw new \InvalidArgumentException('Unsupported file format. Upload a .csv or .xlsx file.'),
        };

        if (count($rawRows) < 2) {
            throw new \InvalidArgumentException('The uploaded contact file must contain a header row and at least one contact row.');
        }

        $headers = array_map(fn ($h) => $this->normalizeHeader((string) $h), $rawRows[0]);
        $phoneIdx = $this->findColumnIndex($headers, ['phone_number', 'phone', 'mobile', 'phonenumber', 'number']);

        if ($phoneIdx === null) {
            throw new \InvalidArgumentException('Contact file must include a "phone_number" (or "phone") column.');
        }

        $nameIdx = $this->findColumnIndex($headers, ['name', 'contact_name', 'full_name']);
        $contextIdx = $this->findColumnIndex($headers, ['context', 'notes', 'prompt_context']);

        $contacts = [];
        $errors = [];
        $seenPhones = [];
        $duplicatesRemoved = 0;

        foreach (array_slice($rawRows, 1) as $offset => $row) {
            $lineNumber = $offset + 2;

            $nonEmpty = array_filter($row, fn ($cell) => trim((string) $cell) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $phone = preg_replace('/[\s\-()]/', '', trim((string) ($row[$phoneIdx] ?? '')));

            if (! preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
                $errors[] = [
                    'row' => $lineNumber,
                    'phone_number' => (string) ($row[$phoneIdx] ?? ''),
                    'reason' => 'Phone number must be in valid E.164 format (e.g. +919876543210).',
                ];
                continue;
            }

            if (isset($seenPhones[$phone])) {
                $duplicatesRemoved++;
                continue;
            }
            $seenPhones[$phone] = true;

            $customColumns = [];
            foreach ($headers as $idx => $header) {
                if ($header === '' || in_array($idx, [$phoneIdx, $nameIdx, $contextIdx], true)) {
                    continue;
                }
                if (array_key_exists($idx, $row) && trim((string) $row[$idx]) !== '') {
                    $customColumns[$header] = trim((string) $row[$idx]);
                }
            }

            $contacts[] = [
                'phone_number' => $phone,
                'name' => $nameIdx !== null ? ($this->nullIfEmpty($row[$nameIdx] ?? null)) : null,
                'context' => $contextIdx !== null ? ($this->nullIfEmpty($row[$contextIdx] ?? null)) : null,
                'custom_columns' => $customColumns,
            ];

            if (count($contacts) > $maxContacts) {
                throw new \InvalidArgumentException("Contact count exceeds the configured limit of {$maxContacts} contacts.");
            }
        }

        return [
            'contacts' => $contacts,
            'errors' => $errors,
            'duplicates_removed' => $duplicatesRemoved,
        ];
    }

    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \InvalidArgumentException('Unable to read uploaded CSV file.');
        }

        while (($data = fgetcsv($handle)) !== false) {
            if (isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]);
            }
            $rows[] = $data;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Pure-PHP XLSX reader (works without ext-zip by reading local ZIP entries + gzinflate).
     */
    private function readXlsx(string $path): array
    {
        $binary = file_get_contents($path);
        if ($binary === false || strlen($binary) < 22) {
            throw new \InvalidArgumentException('Invalid XLSX file.');
        }

        $entries = $this->extractZipEntries($binary);
        if (! isset($entries['xl/worksheets/sheet1.xml'])) {
            throw new \InvalidArgumentException('Could not locate worksheet in XLSX file.');
        }

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $ssXml = @simplexml_load_string($entries['xl/sharedStrings.xml']);
            if ($ssXml instanceof SimpleXMLElement) {
                foreach ($ssXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = @simplexml_load_string($entries['xl/worksheets/sheet1.xml']);
        if (! $sheetXml instanceof SimpleXMLElement) {
            throw new \InvalidArgumentException('Invalid worksheet XML in XLSX file.');
        }

        $rows = [];
        foreach ($sheetXml->sheetData->row ?? [] as $rowNode) {
            $row = [];
            $colIndex = 0;
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                if ($ref !== '') {
                    $colLetters = preg_replace('/\d+/', '', $ref);
                    $targetIdx = $this->columnLettersToIndex($colLetters);
                    while ($colIndex < $targetIdx) {
                        $row[] = '';
                        $colIndex++;
                    }
                }

                $type = (string) $cell['t'];
                $val = (string) ($cell->v ?? '');
                if ($type === 's') {
                    $val = $sharedStrings[(int) $val] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                }
                $row[] = $val;
                $colIndex++;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function extractZipEntries(string $binary): array
    {
        $entries = [];
        $offset = 0;
        $len = strlen($binary);

        while ($offset + 30 <= $len) {
            $sig = substr($binary, $offset, 4);
            if ($sig !== "\x50\x4b\x03\x04") {
                break;
            }

            $header = unpack('vversion/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($binary, $offset + 4, 26));
            $nameStart = $offset + 30;
            $name = substr($binary, $nameStart, $header['namelen']);
            $dataStart = $nameStart + $header['namelen'] + $header['extralen'];
            $compressed = substr($binary, $dataStart, $header['csize']);

            if ($header['method'] === 0) {
                $entries[$name] = $compressed;
            } elseif ($header['method'] === 8) {
                $inflated = @gzinflate($compressed);
                if ($inflated !== false) {
                    $entries[$name] = $inflated;
                }
            }

            $offset = $dataStart + $header['csize'];
        }

        return $entries;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $header), '_'));
    }

    private function findColumnIndex(array $headers, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $idx = array_search($candidate, $headers, true);
            if ($idx !== false) {
                return (int) $idx;
            }
        }

        return null;
    }

    private function nullIfEmpty(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
