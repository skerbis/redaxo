<?php

namespace Redaxo\Core\MediaPool;

use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Http\Context;
use Redaxo\Core\Translation\I18n;
use Redaxo\Core\View\Component\Icon;
use Redaxo\Core\View\Component\IconName;
use Redaxo\Core\View\Component\SideNav;
use Redaxo\Core\View\Component\SideNavItem;
use Redaxo\Core\View\Html;

use function in_array;

/**
 * The media categories as items of a {@see SideNav}, with the number of media in each of them.
 *
 * The root level and the path to the current category are open, as in the linkmap.
 *
 * @internal
 */
final class MediaCategoryTree
{
    /** @var array<int, int> number of media per category id, `0` for the root level */
    private array $counts = [];

    /** @var list<int> */
    private array $openIds = [];

    private MediaPoolPermission $permission;

    /**
     * @param Context $context context of the links, `rex_file_category` and `media_all` are set per link
     * @param int|null $current current category, `0` for the root level and `null` for all media
     */
    public function __construct(
        private readonly Context $context,
        private readonly ?int $current,
    ) {}

    /** @return list<SideNavItem> */
    public function items(): array
    {
        $this->permission = Core::requireUser()->getComplexPerm('media');
        $this->counts = [];
        /** @var array{category_id: int|null, count: int} $row */
        foreach (Sql::factory()->getArray('SELECT category_id, COUNT(*) AS count FROM rex_media GROUP BY category_id') as $row) {
            $this->counts[$row['category_id'] ?? 0] = $row['count'];
        }

        $category = $this->current ? MediaCategory::get($this->current) : null;
        $this->openIds = $category ? [...$category->path, $category->id] : [];

        return [
            $this->item(I18n::msg('pool_all_media'), IconName::Media, ['rex_file_category' => 0, 'media_all' => 1], null === $this->current, array_sum($this->counts)),
            $this->item(I18n::msg('pool_kats_no'), IconName::MediaCategory, ['rex_file_category' => 0, 'media_all' => 0], 0 === $this->current, $this->counts[0] ?? 0, locked: !$this->permission->hasCategoryPerm(0)),
            ...$this->categoryItems(MediaCategory::getRootCategories()),
        ];
    }

    /**
     * @param list<MediaCategory> $categories
     * @return list<SideNavItem>
     */
    private function categoryItems(array $categories): array
    {
        $items = [];
        foreach ($categories as $category) {
            $open = in_array($category->id, $this->openIds, true);

            $items[] = $this->item(
                $category->name,
                $open ? IconName::OpenCategory : IconName::Category,
                ['rex_file_category' => $category->id, 'media_all' => 0],
                $category->id === $this->current,
                $this->counts[$category->id] ?? 0,
                $open ? $this->categoryItems($category->getChildren()) : [],
                !$this->permission->hasCategoryPerm($category->id),
            );
        }

        return $items;
    }

    /**
     * @param array<string, int> $params
     * @param list<SideNavItem> $children
     * @param bool $locked whether the user may only view the media of the category: its icon gets a lock
     */
    private function item(string $label, IconName $icon, array $params, bool $current, int $count, array $children = [], bool $locked = false): SideNavItem
    {
        return new SideNavItem(
            $label,
            $this->context->getUrl($params),
            $current,
            icon: Html::raw((string) new Icon($icon)->render() . ($locked ? (string) new Icon(IconName::Locked, I18n::msg('pool_category_locked'))->render() : '')),
            suffix: $count,
            children: $children,
        );
    }
}
