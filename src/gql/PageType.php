<?php

namespace BisonDigital\VariflowBuilder\Craft\gql;

use BisonDigital\VariflowBuilder\Craft\fields\PageValue;
use BisonDigital\VariflowBuilder\Library\Page\PageTree;
use craft\gql\GqlEntityRegistry;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * A Variflow Builder field's value in GraphQL (BC6), as in Twig: the page rendered by your
 * partials, its sections one by one, and the stored tree for front ends that render it
 * themselves. Under Craft's own schema permissions.
 *
 *   page { html totalSections }
 *   page { sections { id type look pattern heading anchor html } }
 *   page { tree }          # the page as JSON: {"v": 1, "sections": [ … ]}
 */
final class PageType
{
    public const NAME = 'VariflowBuilderPage';
    public const SECTION = 'VariflowBuilderSection';

    public static function get(): ObjectType
    {
        return GqlEntityRegistry::getOrCreate(self::NAME, static fn () => new ObjectType([
            'name' => self::NAME,
            'description' => 'A Variflow Builder page: rendered, by section, or as its tree.',
            'fields' => static fn () => [
                'html' => ['type' => Type::string(), 'description' => 'The whole page, rendered by your partials (what {{ entry.field }} outputs).', 'resolve' => static fn (PageValue $v) => (string) $v],
                'sections' => ['type' => Type::listOf(self::section()), 'description' => 'Each section, rendered.', 'resolve' => static fn (PageValue $v) => $v->getSections()],
                'totalSections' => ['type' => Type::int(), 'description' => 'How many sections the page has.', 'resolve' => static fn (PageValue $v) => $v->getTotalSections()],
                'outline' => ['type' => Type::string(), 'description' => 'A list of the sections\' headings, linked to their anchors.', 'resolve' => static fn (PageValue $v) => (string) $v->getOutline()],
                'tree' => ['type' => Type::string(), 'description' => 'The stored page as JSON ({"v": 1, "sections": [ … ]}), for front ends that render it themselves.', 'resolve' => static fn (PageValue $v) => PageTree::encode($v->tree)],
                'isEmpty' => ['type' => Type::boolean(), 'description' => 'Whether the page has no sections.', 'resolve' => static fn (PageValue $v) => $v->isEmpty()],
            ],
        ]));
    }

    private static function section(): ObjectType
    {
        return GqlEntityRegistry::getOrCreate(self::SECTION, static fn () => new ObjectType([
            'name' => self::SECTION,
            'description' => 'One rendered section of a Variflow Builder page.',
            'fields' => static fn () => [
                'id' => ['type' => Type::string(), 'description' => 'Its id in the tree (s1).', 'resolve' => static fn (array $s) => (string) ($s['id'] ?? '')],
                'type' => ['type' => Type::string(), 'description' => 'Its section shell (hero).', 'resolve' => static fn (array $s) => (string) ($s['type'] ?? '')],
                'look' => ['type' => Type::string(), 'description' => 'Its scheme, or empty.', 'resolve' => static fn (array $s) => (string) ($s['look'] ?? '')],
                'pattern' => ['type' => Type::string(), 'description' => 'The pattern it came from, or empty.', 'resolve' => static fn (array $s) => (string) ($s['pattern'] ?? '')],
                'heading' => ['type' => Type::string(), 'description' => 'Its first heading\'s text.', 'resolve' => static fn (array $s) => (string) ($s['heading'] ?? '')],
                'anchor' => ['type' => Type::string(), 'description' => 'Its outer element\'s id.', 'resolve' => static fn (array $s) => (string) ($s['anchor'] ?? '')],
                'html' => ['type' => Type::string(), 'description' => 'The section, rendered.', 'resolve' => static fn (array $s) => (string) ($s['html'] ?? '')],
            ],
        ]));
    }
}
