<?php

namespace App\Services\Site;

use App\Models\SiteSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SiteSectionService
{
    public function create(array $data, string $page): SiteSection
    {
        return DB::transaction(function () use ($data, $page) {
            $data['page_key'] = $page;
            $data['settings'] ??= [];

            $data['position'] ??= (
                (int) SiteSection::where('page_key', $page)
                    ->max('position')
            ) + 1;

            return SiteSection::create($data);
        });
    }

    public function update(
        SiteSection $section,
        array $data
    ): SiteSection {
        $section->update($data);

        return $section->refresh();
    }

    public function duplicate(
        SiteSection $section,
        string $page
    ): SiteSection {
        return DB::transaction(function () use ($section, $page) {
            $copy = $section->replicate();

            $copy->key = 'section_' . Str::lower(Str::random(16));
            $copy->title = $section->title . ' (копие)';
            $copy->page_key = $page;

            $copy->position = (
                (int) SiteSection::where('page_key', $page)
                    ->max('position')
            ) + 1;

            $copy->is_active = false;
            $copy->save();

            return $copy;
        });
    }

    public function reorder(array $ids, string $page): void
    {
        DB::transaction(function () use ($ids, $page) {
            foreach ($ids as $position => $id) {
                SiteSection::where('page_key', $page)
                    ->whereKey($id)
                    ->update(['position' => $position]);
            }
        });
    }


    public function delete(SiteSection $section): void
    {
        $section->delete();
    }

    public function restore(int $id, string $page): SiteSection
    {
        $section = SiteSection::onlyTrashed()
            ->where('page_key', $page)
            ->findOrFail($id);

        $section->restore();

        return $section->refresh();
    }
}
