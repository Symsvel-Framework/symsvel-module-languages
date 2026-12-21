<?php

declare(strict_types=1);

namespace SymSvel\Module\Languages\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use SymSvel\Module\Settings\Service\SettingManager;

/** Native reference catalog; only modules manage its data, not Back/Core. */
final readonly class LanguageCatalog
{
    public function __construct(
        private Connection $db,
        private SettingManager $settings,
        /** @var iterable<LanguageWriteParticipant> */
        private iterable $writeParticipants = [],
    ) {
    }

    /** @return list<array{iso_code:string,name:string,active:bool,pre_open:bool,primary:bool}> */
    public function allForAdministration(string $locale = ''): array
    {
        return $this->localizedRows($locale);
    }

    /** @return list<array{iso_code:string,name:string,active:bool,pre_open:bool,primary:bool}> */
    public function availableForAdministration(string $locale = ''): array
    {
        return array_values(array_filter($this->localizedRows($locale),
            static fn (array $row): bool => $row['active'] || $row['pre_open']));
    }

    /** @return list<array{iso_code:string,name:string,active:bool,pre_open:bool,primary:bool}> */
    public function activeForAccounts(string $locale = ''): array
    {
        return array_values(array_filter($this->localizedRows($locale),
            static fn (array $row): bool => $row['active']));
    }

    /**
     * The language module owns eligibility, but account modules store only an ISO code.
     * A single active language always resolves to the immutable site primary.
     */
    public function resolveAccountLanguage(?string $candidate): string
    {
        $primary = $this->settings->get('languages.primary_language');
        $active = $this->activeForAccounts();
        if (!is_string($primary) || $primary === '' || $active === []) {
            throw new \DomainException('Site language is not initialized.');
        }
        $codes = array_column($active, 'iso_code');
        if (!in_array($primary, $codes, true)) {
            throw new \DomainException('Site primary language is not active.');
        }
        if (count($active) === 1) {
            return $primary;
        }
        $code = $candidate === null ? $primary : strtolower(trim($candidate));
        if (!preg_match('/^[a-z]{2,4}$/D', $code) || !in_array($code, $codes, true)) {
            throw new \InvalidArgumentException('Language must be active.');
        }
        return $code;
    }

    /** @return list<array{iso_code:string,name:string,active:bool,pre_open:bool,primary:bool}> */
    public function publicLanguages(string $locale = ''): array
    {
        // Public eligibility must use persisted values, including writes
        // inside the current transaction, not staged ORM identity-map state.
        $values=$this->settings->currentValues(['languages.primary_language','languages.multilingual']);
        $multilingual = $values['languages.multilingual'] === '1';
        return array_values(array_filter($this->localizedRows($locale,$values),
            static fn (array $row): bool => $row['active'] && ($multilingual || $row['primary'])));
    }

    /** @return list<array{iso_code:string,name:string,active:bool,pre_open:bool,primary:bool}> */
    private function localizedRows(string $locale,?array $visibilitySettings=null): array
    {
        $primary = $visibilitySettings===null ? $this->settings->get('languages.primary_language') : $visibilitySettings['languages.primary_language'];
        $language = strtolower(explode('-', str_replace('_', '-', trim($locale)))[0]);
        $rows = $this->db->fetchAllAssociative(
            'SELECT iso_code, name, active, pre_open FROM symsvel_languages ORDER BY iso_code',
        );
        $collator = class_exists(\Collator::class) ? new \Collator($language !== '' ? $language : 'en') : null;
        $normalized = array_map(static function (array $row) use ($language, $primary): array {
            $code = (string) $row['iso_code'];
            $native = (string) $row['name'];
            $localized = $language !== '' && class_exists(\Locale::class)
                ? \Locale::getDisplayLanguage($code, $language) : null;
            $display = is_string($localized) && $localized !== '' && $localized !== $code
                ? $localized : $native;
            return [
                'iso_code' => $code,
                'name' => $display,
                'active' => self::databaseBoolean($row['active']),
                'pre_open' => self::databaseBoolean($row['pre_open']),
                'primary' => $code === $primary,
            ];
        }, $rows);

        usort($normalized, static function (array $a, array $b) use ($collator): int {
            $order = $collator !== null
                ? $collator->compare($a['name'], $b['name'])
                : strcasecmp($a['name'], $b['name']);
            return $order !== 0 ? (int) $order : strcmp($a['iso_code'], $b['iso_code']);
        });

        return $normalized;
    }

    private static function databaseBoolean(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
    }

    /** @return array{iso_code:string,active:bool,pre_open:bool} */
    public function update(string $code, bool $active, bool $preOpen): array
    {
        $participant=null;
        foreach ($this->writeParticipants as $candidate) {
            if ($participant!==null) throw new \LogicException('languages.write.conflicting_participants');
            $participant=$candidate;
        }
        if ($participant===null) return $this->writeVisibility($code,$active,$preOpen);
        $called=false;
        $result=$participant->write($this->db,function () use ($code,$active,$preOpen,&$called): array {
            if ($called) throw new \LogicException('languages.write.replayed');
            $called=true;
            return $this->writeVisibility($code,$active,$preOpen);
        });
        if (!$called) throw new \LogicException('languages.write.not_executed');
        return $result;
    }

    private function writeVisibility(string $code,bool $active,bool $preOpen): array
    {
        $primary = $this->settings->currentValues(['languages.primary_language'])['languages.primary_language'];
        if ($code === $primary && !$active) {
            throw new \DomainException('The primary language cannot be disabled.');
        }
        if ($this->db->fetchOne('SELECT iso_code FROM symsvel_languages WHERE iso_code = ?', [$code]) === false) {
            throw new \InvalidArgumentException('Unknown language.');
        }
        $this->db->executeStatement(
            'UPDATE symsvel_languages SET active = ?, pre_open = ? WHERE iso_code = ?',
            [$active, $preOpen, $code],
            [ParameterType::BOOLEAN, ParameterType::BOOLEAN, ParameterType::STRING],
        );
        return ['iso_code' => $code, 'active' => $active, 'pre_open' => $preOpen];
    }

    /** Setup-only, idempotent for the same value; never reassign the primary language. */
    public function initializePrimary(string $code): void
    {
        if (!preg_match('/^[a-z]{2,4}$/D', $code)
            || $this->db->fetchOne('SELECT iso_code FROM symsvel_languages WHERE iso_code = ?', [$code]) === false) {
            throw new \InvalidArgumentException('Unknown primary language.');
        }
        $current = $this->settings->get('languages.primary_language');
        if ($current !== null && $current !== $code) {
            throw new \DomainException('The primary language has already been configured.');
        }

        $this->db->transactional(function () use ($current, $code): void {
            if ($current === null) {
                $this->settings->set('languages.primary_language', $code);
                if ($this->settings->get('languages.multilingual') === null) {
                    $this->settings->set('languages.multilingual', '0');
                }
                $this->settings->flush();
            }
            $this->db->executeStatement('UPDATE symsvel_languages SET active = ? WHERE iso_code = ?',
                [true, $code], [ParameterType::BOOLEAN, ParameterType::STRING]);
        });
    }
}
