<?php
/**
 * Période de dépôt des requêtes pour les statistiques : du … au … (bornes incluses, chacune facultative),
 * et découpage de l'évolution par jour, semaine (lundi → dimanche) ou mois.
 */
final class Periode
{
    public const GRANULARITES = ['auto' => 'Automatique', 'jour' => 'Par jour', 'semaine' => 'Par semaine', 'mois' => 'Par mois'];
    /** Au-delà, l'évolution passe à la granularité suivante (jour → semaine → mois). */
    public const MAX_COLONNES = 370;
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    private function __construct(public readonly ?string $du, public readonly ?string $au)
    {
    }

    /** Dates au format AAAA-MM-JJ ; une date invalide est ignorée ; si du > au, elles sont inversées. */
    public static function depuis(mixed $du, mixed $au): self
    {
        $du = self::date($du);
        $au = self::date($au);
        if ($du !== null && $au !== null && $du > $au) {
            [$du, $au] = [$au, $du];
        }
        return new self($du, $au);
    }

    public static function toute(): self
    {
        return new self(null, null);
    }

    public function estDefinie(): bool
    {
        return $this->du !== null || $this->au !== null;
    }

    /** @return array{du: string, au: string} pour les liens (chaînes vides si absentes) */
    public function parametres(): array
    {
        return ['du' => $this->du ?? '', 'au' => $this->au ?? ''];
    }

    /** 'jour', 'semaine', 'mois' ou 'annee' si la période correspond exactement à l'une de ces unités, sinon null. */
    public function unite(): ?string
    {
        if ($this->du === null || $this->au === null) {
            return null;
        }
        $du = new DateTimeImmutable($this->du);
        $au = new DateTimeImmutable($this->au);
        return match (true) {
            $this->du === $this->au => 'jour',
            $du->format('N') === '1' && $du->modify('+6 days') == $au => 'semaine',
            $du->format('m-d') === '01-01' && $au->format('Y-m-d') === $du->format('Y') . '-12-31' => 'annee',
            $du->format('d') === '01' && $du->modify('last day of this month') == $au => 'mois',
            default => null,
        };
    }

    public function libelle(): string
    {
        if (!$this->estDefinie()) {
            return 'Toute la période';
        }
        if ($this->au === null) {
            return 'Depuis le ' . self::fr($this->du);
        }
        if ($this->du === null) {
            return "Jusqu'au " . self::fr($this->au);
        }
        $du = new DateTimeImmutable($this->du);
        return match ($this->unite()) {
            'jour' => 'Le ' . self::fr($this->du),
            'semaine' => 'Semaine du ' . self::fr($this->du) . ' au ' . self::fr($this->au),
            'mois' => ucfirst(self::MOIS[(int) $du->format('n') - 1]) . ' ' . $du->format('Y'),
            'annee' => 'Année ' . $du->format('Y'),
            default => 'Du ' . self::fr($this->du) . ' au ' . self::fr($this->au),
        };
    }

    /**
     * Période précédente ($sens = -1) ou suivante (+1) : décale d'une unité si la période en est une
     * (jour, semaine, mois, année), sinon de sa durée. Null si une borne manque.
     */
    public function decaler(int $sens): ?self
    {
        if ($this->du === null || $this->au === null) {
            return null;
        }
        $du = new DateTimeImmutable($this->du);
        $au = new DateTimeImmutable($this->au);
        $s = $sens < 0 ? '-' : '+';
        switch ($this->unite()) {
            case 'mois':
                $du = $du->modify("first day of {$s}1 month");
                return new self($du->format('Y-m-d'), $du->modify('last day of this month')->format('Y-m-d'));
            case 'annee':
                $an = (int) $du->format('Y') + ($sens < 0 ? -1 : 1);
                return new self("$an-01-01", "$an-12-31");
            default:
                $jours = (int) $du->diff($au)->days + 1;
                return new self($du->modify("$s$jours days")->format('Y-m-d'), $au->modify("$s$jours days")->format('Y-m-d'));
        }
    }

    /** @return array<string, self> raccourcis proposés à l'écran, par libellé */
    public static function raccourcis(string $aujourdhui): array
    {
        $j = new DateTimeImmutable($aujourdhui);
        $lundi = $j->modify('-' . ((int) $j->format('N') - 1) . ' days');
        return [
            "Aujourd'hui" => new self($j->format('Y-m-d'), $j->format('Y-m-d')),
            'Cette semaine' => new self($lundi->format('Y-m-d'), $lundi->modify('+6 days')->format('Y-m-d')),
            'Ce mois' => new self($j->format('Y-m-01'), $j->format('Y-m-t')),
            'Cette année' => new self($j->format('Y-01-01'), $j->format('Y-12-31')),
            'Tout' => self::toute(),
        ];
    }

    /**
     * Granularité de l'évolution entre $debut et $fin : « auto » = jour jusqu'à 31 jours, semaine jusqu'à 183, mois
     * au-delà ; une granularité qui donnerait plus de MAX_COLONNES colonnes passe à la suivante.
     *
     * @return array{0: string, 1: bool} [granularité retenue, true si elle diffère de celle demandée (hors auto)]
     */
    public static function granularite(string $demandee, string $debut, string $fin): array
    {
        $jours = (int) (new DateTimeImmutable($debut))->diff(new DateTimeImmutable($fin))->days + 1;
        $par = match ($demandee) {
            'jour', 'semaine', 'mois' => $demandee,
            default => $jours <= 31 ? 'jour' : ($jours <= 183 ? 'semaine' : 'mois'),
        };
        while ($par !== 'mois' && count(self::colonnes($par, $debut, $fin)) > self::MAX_COLONNES) {
            $par = $par === 'jour' ? 'semaine' : 'mois';
        }
        return [$par, in_array($demandee, ['jour', 'semaine', 'mois'], true) && $par !== $demandee];
    }

    /**
     * Colonnes continues de l'évolution, de la colonne contenant $debut à celle contenant $fin.
     * cle : jour AAAA-MM-JJ, semaine = son lundi AAAA-MM-JJ, mois AAAA-MM ; libelle complet (Excel), court (écran).
     *
     * @return list<array{cle: string, libelle: string, court: string}>
     */
    public static function colonnes(string $par, string $debut, string $fin): array
    {
        $d = new DateTimeImmutable($debut);
        $f = new DateTimeImmutable($fin);
        [$d, $pas] = match ($par) {
            'jour' => [$d, '+1 day'],
            'semaine' => [$d->modify('-' . ((int) $d->format('N') - 1) . ' days'), '+7 days'],
            default => [$d->modify('first day of this month'), 'first day of +1 month'],
        };
        $colonnes = [];
        for (; $d <= $f; $d = $d->modify($pas)) {
            $colonnes[] = match ($par) {
                'jour' => ['cle' => $d->format('Y-m-d'), 'libelle' => $d->format('d/m/Y'), 'court' => $d->format('d/m')],
                'semaine' => ['cle' => $d->format('Y-m-d'), 'libelle' => 'Semaine du ' . $d->format('d/m/Y'), 'court' => 'sem. ' . $d->format('d/m')],
                default => ['cle' => $d->format('Y-m'), 'libelle' => fmt_mois($d->format('Y-m')), 'court' => fmt_mois($d->format('Y-m'))],
            };
        }
        return $colonnes;
    }

    private static function date(mixed $v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v = trim($v))) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
    }

    private static function fr(string $date): string
    {
        return (new DateTimeImmutable($date))->format('d/m/Y');
    }
}
