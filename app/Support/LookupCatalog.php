<?php

namespace App\Support;

use App\Models\LookupOption;

class LookupCatalog
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function governorates(): array
    {
        $configured = collect(config('rento.lookups.governorates', []));
        $managed = LookupOption::query()
            ->where('type', 'governorate')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['value', 'label'])
            ->map(fn (LookupOption $option): array => [
                'value' => $option->value,
                'label' => $option->label,
            ]);

        return $configured->concat($managed)->unique('value')->values()->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function universities(): array
    {
        $fromConfiguredColleges = collect(config('rento.lookups.colleges', []))
            ->pluck('university')
            ->filter()
            ->unique()
            ->map(fn (string $university): array => [
                'value' => $university,
                'label' => $university,
            ]);

        $managed = LookupOption::query()
            ->where('type', 'university')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['value', 'label'])
            ->map(fn (LookupOption $option): array => [
                'value' => $option->value,
                'label' => $option->label,
            ]);

        return $fromConfiguredColleges->concat($managed)->unique('value')->values()->all();
    }

    /**
     * @return list<array{value: string, label: string, university: string}>
     */
    public function colleges(): array
    {
        $configured = collect(config('rento.lookups.colleges', []))->map(
            fn (array $college): array => [
                'value' => $college['value'],
                'label' => $college['label'] ?? $college['value'],
                'university' => $college['university'],
            ],
        );

        $managed = LookupOption::query()
            ->where('type', 'college')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['value', 'label', 'parent_value'])
            ->map(fn (LookupOption $option): array => [
                'value' => $option->value,
                'label' => $option->label,
                'university' => $option->parent_value,
            ]);

        return $configured->concat($managed)
            ->unique(fn (array $college): string => $college['value'].'|'.$college['university'])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function religions(): array
    {
        return LookupOption::query()
            ->where('type', 'religion')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['value', 'label'])
            ->map(fn (LookupOption $option): array => [
                'value' => $option->value,
                'label' => $option->label,
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    public function governorateValues(): array
    {
        return array_column($this->governorates(), 'value');
    }

    /**
     * @return list<string>
     */
    public function collegeValues(): array
    {
        return array_values(array_unique(array_column($this->colleges(), 'value')));
    }

    /**
     * @return list<string>
     */
    public function religionValues(): array
    {
        return array_column($this->religions(), 'value');
    }

    public function universityExists(string $university): bool
    {
        return collect($this->universities())->contains(
            fn (array $item): bool => $item['value'] === $university,
        );
    }

    public function collegeBelongsToUniversity(string $college, string $university): bool
    {
        return collect($this->colleges())->contains(
            fn (array $item): bool => $item['value'] === $college
                && $item['university'] === $university,
        );
    }

    /**
     * @param  'governorate'|'university'|'college'  $type
     */
    public function valueExists(string $type, string $value, string $parentValue = ''): bool
    {
        return match ($type) {
            'governorate' => collect($this->governorates())->contains(
                fn (array $item): bool => $item['value'] === $value,
            ),
            'university' => $this->universityExists($value),
            'college' => $this->collegeBelongsToUniversity($value, $parentValue),
            'religion' => collect($this->religions())->contains(fn (array $item): bool => $item['value'] === $value),
            default => false,
        };
    }

    /**
     * @return array{
     *     governorates: list<array{value: string, label: string}>,
     *     universities: list<array{value: string, label: string}>,
     *     colleges: list<array{value: string, label: string, university: string}>,
     *     religions: list<array{value: string, label: string}>
     * }
     */
    public function all(): array
    {
        return [
            'governorates' => $this->governorates(),
            'universities' => $this->universities(),
            'colleges' => $this->colleges(),
            'religions' => $this->religions(),
        ];
    }
}
