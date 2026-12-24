<?php

namespace App\Statements;

use App\Finance\Excel\Finding;
use App\Models\Statement;
use App\Models\StatementCode;
use App\Models\StatementInput;
use App\Models\StatementLine;
use App\Support\Tenant;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Budget und Jahresrechnung der ganzen Schulgemeinde: aus dem PDF einlesen, bearbeiten, löschen. Einziger Schreibweg für
 * diese Daten (A7). Summen werden nie gespeichert, sondern bei jeder Anzeige gerechnet.
 *
 * @phpstan-import-type Values from StatementPdfReader
 */
final class StatementService
{
    private const SECTIONS = ['3' => 'er', '4' => 'er', '5' => 'ir_vv', '6' => 'ir_vv', '7' => 'ir_fv', '8' => 'ir_fv', '1' => 'balance', '2' => 'balance'];

    public function import(string $path, string $originalName, bool $replace = false): Statement
    {
        $reader = StatementPdfReader::read($path);
        $data = new StatementAssembler($reader);
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Die Datei konnte nicht gelesen werden.');
        }

        return DataChanges::withSource('import', fn () => DB::transaction(function () use ($reader, $data, $content, $originalName, $replace) {
            $existing = Statement::query()->where('kind', $reader->kind)->where('year', $reader->year)->first();
            if ($existing !== null) {
                if (! $replace) {
                    throw new RuntimeException("{$existing->title()} der Schulgemeinde besteht bereits. Zum Ersetzen «bestehende ersetzen» wählen.");
                }
                $this->delete($existing);
            }
            $target = 'finance/abschluesse/'.Tenant::id().'/'.Str::uuid7().'.pdf';
            Storage::disk((string) config('finance.disk'))->put($target, $content);
            $statement = Statement::query()->create([
                'kind' => $reader->kind, 'year' => $reader->year, 'entity' => $reader->entity,
                'original_name' => mb_substr(basename($originalName), 0, 255), 'storage_path' => $target,
                'sha256' => hash('sha256', $content), 'size_bytes' => strlen($content), 'page_map' => $reader->pageMap,
                'closing_institution' => $data->closingInstitution, 'closing_function' => $data->closingFunction,
            ]);
            foreach ($reader->names as $scheme => $names) {
                foreach ($names as $code => $name) {
                    StatementCode::query()->create(['statement_id' => $statement->id, 'scheme' => $scheme, 'code' => (string) $code, 'name' => $name]);
                }
            }
            foreach ($data->lines as $line) {
                [$current, $compare, $prior] = $line['cents'];
                unset($line['cents']);
                StatementLine::query()->create($line + ['statement_id' => $statement->id, 'current_cents' => $current, 'compare_cents' => $compare, 'prior_cents' => $prior]);
            }
            $known = StatementAnnex::inputs($reader->kind);
            foreach (array_intersect_key($reader->inputs, $known) as $key => $values) {
                if (array_filter($values, fn (?int $v) => $v !== null) !== []) {
                    StatementInput::query()->create(['statement_id' => $statement->id, 'key' => $key] + self::inputValues($values));
                }
            }
            [$passed, $differences] = $this->compare($reader, new StatementReport($statement));
            $findings = [...$reader->findings, ...$data->findings, ...$differences];
            $statement->update(['checks_passed' => $passed, 'findings' => array_map(fn (Finding $f) => $f->toArray(), $findings)]);

            return $statement;
        }));
    }

    /**
     * Zeile ändern. Gehört sie zu einer Dimension, zieht die Zeile der Institution um dieselbe Differenz nach.
     *
     * @param  array{current_cents: int|null, compare_cents: int|null, prior_cents: int|null, note?: string|null}  $data
     */
    public function updateLine(StatementLine $line, array $data, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($line, $data, $lockVersion) {
            $line->assertLockVersion($lockVersion);
            $before = $line->cents();
            $line->fill($data);
            if (! $line->isDirty()) {
                return;
            }
            $line->save();
            $this->follow($line, $before, $line->cents());
            $this->touch($line->statement()->firstOrFail());
        });
    }

    /**
     * Neue Zeile. Der Abschnitt ergibt sich aus der Kontonummer.
     *
     * @param  array{account_code: string, account_name?: string|null, institution_code?: string|null, dimension_code?: string|null, project_code?: string|null, project_name?: string|null, current_cents: int|null, compare_cents: int|null, prior_cents: int|null, note?: string|null}  $data
     */
    public function addLine(Statement $statement, array $data): StatementLine
    {
        return DB::transaction(function () use ($statement, $data) {
            $section = self::SECTIONS[$data['account_code'][0]] ?? throw new InvalidArgumentException('Die Kontonummer beginnt mit 1 bis 8.');
            $balance = $section === 'balance';
            $line = [
                'statement_id' => $statement->id, 'section' => $section, 'account_code' => $data['account_code'],
                'institution_code' => $balance ? null : ($data['institution_code'] ?? null),
                'project_code' => str_starts_with($section, 'ir') ? ($data['project_code'] ?? null) : null,
            ];
            if (! $balance && $line['institution_code'] === null) {
                throw new InvalidArgumentException('Bitte die Institution wählen.');
            }
            if ($balance && ! (new StatementReport($statement))->hasBalance()) {
                throw new InvalidArgumentException('Ein Budget hat keine Bilanz.');
            }
            if (! $balance && ! $statement->codes()->where('scheme', 'institution')->where('code', $line['institution_code'])->exists()) {
                throw new InvalidArgumentException('Diese Institution gibt es im Abschluss nicht.');
            }
            $amounts = array_intersect_key($data, array_flip(['current_cents', 'compare_cents', 'prior_cents']));
            $dimension = $section === 'er' ? ($data['dimension_code'] ?? null) : null;
            $existing = $statement->lines()->where(array_diff_key($line, ['statement_id' => 1]))->first();
            if ($existing !== null && $dimension === null) {
                throw new InvalidArgumentException('Diese Zeile besteht schon. Bitte dort bearbeiten.');
            }
            $this->name($statement, $balance ? 'balance' : 'account', $data['account_code'], $data['account_name'] ?? null);
            if ($line['project_code'] !== null) {
                $this->name($statement, 'project', $line['project_code'], $data['project_name'] ?? null);
            }
            $result = null;
            if ($dimension !== null) {
                if (! $statement->codes()->where('scheme', 'dimension')->where('code', "{$line['institution_code']}/{$dimension}")->exists()) {
                    throw new InvalidArgumentException('Diese Dimension gibt es bei der Institution nicht.');
                }
                $dimensionLine = ['section' => 'er_dim', 'dimension_code' => $dimension, 'account_code' => $this->dimensionAccount($statement, $data['account_code'])] + $line;
                if ($statement->lines()->where(array_diff_key($dimensionLine, ['statement_id' => 1, 'project_code' => 1]))->exists()) {
                    throw new InvalidArgumentException('Diese Zeile besteht schon. Bitte dort bearbeiten.');
                }
                $this->name($statement, 'account', $dimensionLine['account_code'], $data['account_name'] ?? null);
                $result = StatementLine::query()->create($dimensionLine + $amounts);
            }
            if ($result !== null && $existing instanceof StatementLine) {
                $this->follow($result, [null, null, null], $result->cents());
            } else {
                $result = StatementLine::query()->create($line + $amounts + [
                    'function_code' => $balance ? null : $this->functionOf($statement, (string) $line['institution_code']),
                    'note' => $data['note'] ?? null,
                ]);
            }
            $this->touch($statement);

            return $result;
        });
    }

    /**
     * Angabe erfassen oder ändern, die sich nicht rechnen lässt.
     *
     * @param  array{int|null, int|null, int|null}  $values  Hundertstel; Spalten, die es bei dieser Angabe nicht gibt, bleiben leer
     */
    public function updateInput(Statement $statement, string $key, array $values, mixed $lockVersion = null): void
    {
        $definition = StatementAnnex::inputs($statement->kind)[$key] ?? throw new InvalidArgumentException('Diese Angabe gibt es bei diesem Abschluss nicht.');
        foreach ([0, 1, 2] as $i) {
            $values[$i] = in_array($i, $definition['columns'], true) ? $values[$i] : null;
        }
        DB::transaction(function () use ($statement, $key, $values, $lockVersion) {
            $input = $statement->inputs()->where('key', $key)->first() ?? new StatementInput(['statement_id' => $statement->id, 'key' => $key]);
            if ($input->exists) {
                $input->assertLockVersion($lockVersion);
            }
            $input->fill(self::inputValues($values));
            if ($input->isDirty()) {
                $input->save();
                $this->touch($statement);
            }
        });
    }

    /**
     * @param  array{int|null, int|null, int|null}  $values
     * @return array{current_value: int|null, compare_value: int|null, prior_value: int|null}
     */
    private static function inputValues(array $values): array
    {
        return ['current_value' => $values[0], 'compare_value' => $values[1], 'prior_value' => $values[2]];
    }

    public function deleteLine(StatementLine $line, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($line, $lockVersion) {
            $line->assertLockVersion($lockVersion);
            $this->follow($line, $line->cents(), [null, null, null]);
            $statement = $line->statement()->firstOrFail();
            $line->delete();
            $this->touch($statement);
        });
    }

    /** Abschluss mit allen Zeilen und dem gespeicherten PDF löschen. */
    public function delete(Statement $statement, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($statement, $lockVersion) {
            $statement->assertLockVersion($lockVersion);
            $path = $statement->storage_path;
            $statement->delete();
            DB::afterCommit(fn () => Storage::disk((string) config('finance.disk'))->delete($path));
        });
    }

    /**
     * Differenz einer Dimension auf die Zeile der Institution übertragen. In der Jahresrechnung stehen Dimensionen nur auf
     * dem vierstelligen Konto; gibt es mehrere passende Konten, bleibt der Unterschied als offene Kontrolle sichtbar.
     *
     * @param  array{int|null, int|null, int|null}  $before
     * @param  array{int|null, int|null, int|null}  $after
     */
    private function follow(StatementLine $line, array $before, array $after): void
    {
        if (! str_ends_with($line->section, '_dim')) {
            return;
        }
        $main = StatementLine::query()->where('statement_id', $line->statement_id)->where('section', substr($line->section, 0, -4))
            ->where('institution_code', $line->institution_code)->where('account_code', 'like', $line->account_code.'%')->get();
        $target = $main->first();
        if ($main->count() !== 1 || $target === null) {
            return;
        }
        $cents = $target->cents();
        foreach ($cents as $i => $value) {
            $difference = (int) $after[$i] - (int) $before[$i];
            $cents[$i] = $difference === 0 ? $value : (int) $value + $difference;
        }
        $target->update(['current_cents' => $cents[0], 'compare_cents' => $cents[1], 'prior_cents' => $cents[2]]);
    }

    private function dimensionAccount(Statement $statement, string $account): string
    {
        $short = $statement->lines()->where('section', 'er_dim')->whereRaw('length(account_code) = 4')->exists();

        return $short ? substr($account, 0, 4) : $account;
    }

    private function functionOf(Statement $statement, string $institution): ?string
    {
        $line = $statement->lines()->where('institution_code', $institution)->whereNotNull('function_code')->orderBy('section')->first();

        return $line?->function_code;
    }

    private function name(Statement $statement, string $scheme, string $code, ?string $name): void
    {
        if (! $statement->codes()->where('scheme', $scheme)->where('code', $code)->exists()) {
            $name = trim((string) $name);
            if ($name === '') {
                throw new InvalidArgumentException($scheme === 'project' ? 'Das Vorhaben ist neu. Bitte eine Bezeichnung angeben.' : 'Das Konto ist neu. Bitte eine Bezeichnung angeben.');
            }
            StatementCode::query()->create(['statement_id' => $statement->id, 'scheme' => $scheme, 'code' => $code, 'name' => mb_substr($name, 0, 300)]);
        }
    }

    private function touch(Statement $statement): void
    {
        $statement->update(['edited_at' => now()]);
    }

    /**
     * Gelesene Totale mit den gerechneten vergleichen.
     *
     * @return array{int, list<Finding>}
     */
    private function compare(StatementPdfReader $reader, StatementReport $report): array
    {
        $passed = 0;
        $findings = [];
        $check = function (string $view, string $code, array $printed, array $calculated, int $tolerance = 0) use (&$passed, &$findings): void {
            foreach ($printed as $i => $value) {
                if ($value === null) {
                    continue;
                }
                $difference = (int) ($calculated[$i] ?? 0) - $value;
                if (abs($difference) <= $tolerance) {
                    $passed++;
                } else {
                    $findings[] = Finding::warning($view, $code, 'Das Total im PDF weicht von der Summe der Zeilen ab, Unterschied CHF '.number_format($difference / 100, 2, '.', "'").'.');
                }
            }
        };
        foreach ($reader->totals as $view => $totals) {
            if (! array_key_exists($view, $report->available())) {
                continue;
            }
            $rows = [];
            $institution = '';
            foreach ($report->table($view)['rows'] as $row) {
                if ($row['type'] !== 'group' || $row['code'] === null) {
                    continue;
                }
                $institution = $row['level'] === 0 ? $row['code'] : $institution;
                $rows[str_ends_with($view, '_dimension') ? "{$institution}/{$row['code']}" : $row['code']] = $row['cells'];
            }
            foreach ($totals as $code => $printed) {
                // Bilanz: gelesen ist das Ende zuerst, gezeigt wird der Anfang zuerst
                $printed = $view === 'balance' ? [$printed[1], $printed[0]] : $printed;
                $check(StatementReport::VIEWS[$view][1], (string) $code, $printed, $rows[$code] ?? []);
            }
        }
        $steps = [];
        foreach ($report->table('er_steps')['rows'] as $row) {
            $steps[(string) $row['code']] = $row['cells'];
        }
        foreach ($reader->steps as $code => $printed) {
            $check('Gestufter Erfolgsausweis', (string) $code, $printed, $steps[$code] ?? [], 100);   // im Budget auf Franken gerundet
        }

        $annex = new StatementAnnex($report, $report->statement);
        $cash = $reader->cash === [] ? [] : $annex->cashValues();
        foreach ($reader->cash as $key => $printed) {
            $check('Geldflussrechnung', $key, [$printed[0]], [$cash[$key][0] ?? 0], 100);
        }
        foreach ($reader->printed as $label => $printed) {
            [$view, $name] = explode(':', $label, 2);
            foreach ($report->table($view)['rows'] as $row) {
                if (str_starts_with($row['name'], $name)) {
                    $check(StatementReport::VIEWS[$view][1], $name, $printed, $row['cells'], 200);   // auf Franken gerundet

                    break;
                }
            }
        }
        $ratios = $reader->ratios === [] ? [] : $annex->ratios();
        foreach ($reader->ratios as $key => $printed) {
            foreach ($printed as $i => $text) {
                $value = $ratios[$key][$i] ?? null;
                if ($text === null || $value === null) {
                    continue;
                }
                $value = $key === 'debt_per_person' ? $value / 100 : $value * 100;
                $decimals = strlen(explode('.', $text)[1] ?? '');
                if (abs(round($value, $decimals) - (float) $text) < 0.0001) {
                    $passed++;
                } else {
                    $name = ['self_financing' => 'Selbstfinanzierungsgrad', 'interest' => 'Zinsbelastungsanteil', 'debt_quotient' => 'Nettoverschuldungsquotient', 'debt_per_person' => 'Nettoschuld I pro Person'][$key];
                    $year = $reader->kind->columns($reader->year)[$i];
                    $findings[] = Finding::warning('Finanzkennzahlen', null, "{$name}, {$year}: Im PDF steht {$text}, gerechnet sind ".number_format($value, $decimals, '.', '').'.');
                }
            }
        }

        return [$passed, $findings];
    }
}
