<?php

namespace App\Support\Watch;

use App\Enums\WatchKind;
use App\Models\Solution;
use App\Support\Documentation\ReaderUrls;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A dry run as a Markdown page, in Portuguese: the person deciding whether iSol
 * read the cadernos right is the one who reads it.
 */
final class ScanReport
{
    /**
     * @param  list<PageScan>  $scans
     * @param  Collection<int, Solution>  $ownerless
     */
    public function __construct(
        private readonly array $scans,
        private readonly Collection $ownerless,
        private readonly bool $asked,
    ) {}

    /** @return array<string, int> */
    public function totals(): array
    {
        $findings = $this->findings();

        return [
            'Páginas lidas'                   => count($this->scans),
            'Páginas com algo a perguntar'    => count(array_filter($this->scans, fn (PageScan $s): bool => $s->candidates > 0)),
            'Chamadas ao modelo'              => array_sum(array_map(fn (PageScan $s): int => $s->calls, $this->scans)),
            'Caracteres enviados'             => array_sum(array_map(fn (PageScan $s): int => $s->chars, $this->scans)),
            'Itens encontrados'               => count($findings),
            'Possivelmente antigos'           => array_sum(array_map(fn (PageScan $s): int => count(array_filter($s->findings, $s->isStale(...))), $this->scans)),
            'Sem responsável'                 => $this->flagged('Sem responsável'),
            'Responsável a confirmar'         => $this->flagged('Responsável a confirmar'),
            'Sem data'                        => $this->flagged('Sem data'),
            'Já concluídos (ignorados)'       => array_sum(array_map(fn (PageScan $s): int => $s->closed, $this->scans)),
            'Históricos (ignorados)'          => array_sum(array_map(fn (PageScan $s): int => $s->historical, $this->scans)),
            'Fases de projeto (ignoradas)'    => array_sum(array_map(fn (PageScan $s): int => count($s->phases), $this->scans)),
            'Fora do critério'                => array_sum(array_map(fn (PageScan $s): int => count($s->outside), $this->scans)),
            'Segurados por regras'            => array_sum(array_map(fn (PageScan $s): int => count($s->held), $this->scans)),
            'Recusados pela validação'        => array_sum(array_map(fn (PageScan $s): int => count($s->rejections), $this->scans)),
            'Páginas com credencial exposta'  => count(array_filter($this->scans, fn (PageScan $s): bool => $s->exposed !== [])),
            'Soluções ativas sem responsável' => $this->ownerless->count(),
            'Páginas que falharam'            => count(array_filter($this->scans, fn (PageScan $s): bool => $s->error !== null)),
        ];
    }

    public function markdown(): string
    {
        $out = '# iSol proativo: o que a leitura encontrou' . "\n\n"
            . 'Gerado em ' . now((string) config('app.display_timezone'))->format('d/m/Y H:i') . '. Simulação: nada foi gravado nem enviado.' . "\n\n"
            . "| | |\n|---|---|\n";

        foreach ($this->totals() as $label => $count) {
            $out .= "| {$label} | " . number_format($count, 0, ',', '.') . " |\n";
        }

        if (! $this->asked) {
            $out .= "\nO modelo não foi consultado (`--no-model`): os itens ficam zerados.\n";
        }

        $out .= $this->exposedSection();

        foreach (WatchKind::cases() as $kind) {
            $out .= $this->kindSection($kind);
        }

        return $out . $this->staleSection() . $this->ownerlessSection() . $this->outsideSection() . $this->phasesSection() . $this->heldSection() . $this->rejectionsSection() . $this->failuresSection();
    }

    private function kindSection(WatchKind $kind): string
    {
        $out = '';
        $count = 0;

        foreach ($this->scans as $scan) {
            $findings = array_filter($scan->findings, fn (WatchFinding $f): bool => $f->kind === $kind && ! $scan->isStale($f));

            if ($findings === []) {
                continue;
            }

            $out .= "\n### " . $this->pageName($scan) . "\n";

            foreach ($findings as $finding) {
                $count++;
                $out .= $this->finding($scan, $finding);
            }
        }

        return $count === 0 ? '' : "\n## {$kind->label()} ({$count})\n" . $out;
    }

    /** By page, one line per item: whole pages are history, and are judged as such. */
    private function staleSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            $findings = array_filter($scan->findings, $scan->isStale(...));

            if ($findings === []) {
                continue;
            }

            $out .= "\n### [" . $this->pageName($scan) . '](' . $this->url($scan, null) . ")\n\n"
                . ($scan->isRetired() ? 'O título diz que a página é obsoleta. ' : '')
                . 'Data mais recente na página: ' . ($scan->newestDate?->setTimezone((string) config('app.display_timezone'))->format('d/m/Y') ?? 'nenhuma') . "\n\n";

            foreach ($findings as $f) {
                $out .= "- {$f->title}" . ($f->due ? " (prazo: {$f->due->label()})" : '')
                    . ($f->owners->literal ? " · {$f->owners->literal}" : '') . ($f->status ? " · {$f->status}" : '') . "\n";
            }
        }

        return $out === '' ? '' : "\n## Possivelmente antigos\n\n"
            . 'O prazo, ou a data mais recente da página, passou há mais de ' . (int) config('watch.stale_after_days') . " dias, ou o título diz que a página é obsoleta. Ainda vale?\n" . $out;
    }

    private function finding(PageScan $scan, WatchFinding $f): string
    {
        $facts = array_filter([
            $f->due ? '**' . $f->due->label() . '**' : null,
            $f->period?->label(),
            $f->lastDone ? 'última vez em ' . $f->lastDone->label() : null,
            $f->owners->people !== [] ? implode(' e ', $f->owners->people) : null,
            $f->status ? 'status: ' . $f->status : null,
            $f->statement->label(),
            $f->risk?->label(),
        ]);

        $out = "\n- **{$f->title}**\n"
            . '  - ' . implode(' · ', $facts) . "\n"
            . ($f->missing() !== [] ? '  - ⚠️ ' . implode(' · ', $f->missing()) . ($f->owners->people === [] && $f->owners->literal ? " (a página diz: \"{$f->owners->literal}\")" : '') . "\n" : '')
            . '  - Trecho: "' . Str::limit(str_replace("\n", ' … ', $f->evidence), 400) . '" ([' . $f->section . '](' . $this->url($scan, $f->anchor) . "))\n";

        foreach (['Se falhar' => $f->impact, 'O que fazer' => $f->instructions, 'Quem acionar' => $f->contacts, 'Ressalva da página' => array_filter([$f->sourceNote]), 'Validação' => $f->notes] as $label => $lines) {
            if ($lines !== []) {
                $out .= "  - {$label}: " . Str::limit(implode(' / ', $lines), 400) . "\n";
            }
        }

        return $out;
    }

    private function exposedSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            foreach ($scan->exposed as $section) {
                $out .= '- [' . $this->pageName($scan) . " › {$section->heading}](" . $this->url($scan, $section->anchor) . "):\n";

                foreach (array_count_values($section->exposed) as $hint => $times) {
                    $out .= "  - {$hint}" . ($times > 1 ? " ({$times} vezes)" : '') . "\n";
                }
            }
        }

        return $out === '' ? '' : "\n## Possíveis credenciais em texto aberto\n\nOs valores não aparecem aqui. Confira a página e use \"Valor protegido\" no editor.\n\n" . $out;
    }

    private function ownerlessSection(): string
    {
        return $this->ownerless->isEmpty() ? '' : "\n## Soluções ativas sem responsável ({$this->ownerless->count()})\n\n"
            . "Nenhuma pessoa como owner técnico, gestor ou suporte.\n\n"
            . $this->ownerless->map(fn (Solution $s): string => "- [{$s->name}](" . route('solutions.show', $s) . ')')->implode("\n") . "\n";
    }

    /** The call is the model's, so each one is listed with its reason. */
    private function outsideSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            foreach ($scan->outside as $finding) {
                $out .= '- ' . $this->pageName($scan) . ": {$finding->title} ({$finding->risk?->label()})\n";
            }
        }

        return $out === '' ? '' : "\n## Fora do critério\n\nTarefas que não ameaçam um sistema em uso. Não entram no painel, e ficam na aba \"Fora do critério\".\n\n" . $out;
    }

    /** Titles only: enough to see whether a real task was taken for a phase. */
    private function phasesSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            foreach ($scan->phases as $title) {
                $out .= '- ' . $this->pageName($scan) . ": {$title}\n";
            }
        }

        return $out === '' ? '' : "\n## Fases de projeto (ignoradas)\n\nNão entram no painel: o projeto já as acompanha.\n\n" . $out;
    }

    private function heldSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            foreach ($scan->held as [$finding, $rule]) {
                $out .= '- ' . $this->pageName($scan) . ": {$finding->title} (regra: {$rule->text})\n";
            }
        }

        return $out === '' ? '' : "\n## Segurados por regras\n\n" . $out;
    }

    private function rejectionsSection(): string
    {
        $out = '';

        foreach ($this->scans as $scan) {
            foreach ($scan->rejections as $rejection) {
                $out .= '- ' . $this->pageName($scan) . ": {$rejection['title']} — {$rejection['reason']}\n";
            }
        }

        return $out === '' ? '' : "\n## Recusados pela validação\n\n" . $out;
    }

    private function failuresSection(): string
    {
        $failed = array_filter($this->scans, fn (PageScan $s): bool => $s->error !== null);

        return $failed === [] ? '' : "\n## Páginas que falharam\n\n"
            . implode("\n", array_map(fn (PageScan $s): string => '- ' . $this->pageName($s) . ": {$s->error}", $failed)) . "\n";
    }

    private function pageName(PageScan $scan): string
    {
        return $scan->page->notebook->name . ' › ' . $scan->page->title;
    }

    private function url(PageScan $scan, ?string $anchor): string
    {
        $page = $scan->page;
        $url = $page->notebook->isPublished()
            ? ReaderUrls::knowledgeBase($page->notebook)->page($page->slug)
            : route('notebooks.pages.edit', [$page->notebook, $page]);

        return $anchor === null ? $url : $url . '#' . rawurlencode($anchor);
    }

    private function flagged(string $flag): int
    {
        return count(array_filter($this->findings(), fn (WatchFinding $f): bool => in_array($flag, $f->missing(), true)));
    }

    /** @return list<WatchFinding> */
    private function findings(): array
    {
        return array_merge(...array_map(fn (PageScan $s): array => $s->findings, $this->scans), ...[[]]);
    }
}
