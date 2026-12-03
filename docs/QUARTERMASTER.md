---
description: >-
  A fluent, args-first query builder for WP_Query and WP_Term_Query.
  WordPress-native under the hood — no ORM, no magic, no lock-in.
---

# ⚓ Quartermaster

Quartermaster is a fluent, args-first query builder for `WP_Query` and `WP_Term_Query`. It helps you build complex query arrays in readable, composable steps while staying **100% WordPress-native under the hood**.

Think of it as a reliable quartermaster for your query cargo — you decide what goes aboard, nothing gets smuggled in. 🧭

> [!TIP]
> Quartermaster ships as a **standalone package** in the PressGang ecosystem. It does **not** depend on the PressGang theme framework — you can use it in any WordPress project.

## 📦 Install

**Terminal**

```bash
composer require pressgang-wp/quartermaster
```

**Requirements:** PHP 8.3+

---

## ✨ Why Fluent?

`WP_Query` arrays are powerful, but as they grow they become harder to scan, review, and refactor.

```mermaid
graph LR
    A["✍️ Fluent methods"] --> B["📦 Plain WP args"]
    B --> C["⚙️ WP_Query / WP_Term_Query"]
    C --> D["📋 Posts or Terms"]
```

| | Benefit | How |
|---|---|---|
| 📖 | **Better readability** | Query intent is expressed step-by-step |
| 🧩 | **Better composability** | Add or remove clauses without rewriting a large array |
| 🛡️ | **Better safety** | Methods are explicit about which WP args they set |
| 🔍 | **Better debugging** | Inspect exact output with `toArgs()` and `explain()` |

You still end up with **plain WordPress args**. No ORM. No hidden query engine. No lock-in. Just well-organised cargo. ⚓

> [!NOTE]
> Sometimes raw `WP_Query` is fine — if your query is short and static, use it. Quartermaster shines when queries evolve, branch, or need to be composed without losing your bearings.

---

## 👀 Before and After

Three real queries, as typically written in a theme — and the same queries with Quartermaster. In every case the "after" produces a **plain `WP_Query` args array** you can inspect with `toArgs()`.

### 1. Upcoming events, soonest first

The classic meta-date query: filter by an ACF date field, order by the same field, paginate.

<details open markdown="1">
<summary>😩 Before</summary>

**Controller**

```php linenums="1"
$events = new WP_Query([
    'post_type'      => 'event',
    'post_status'    => 'publish',
    'posts_per_page' => 12,
    'paged'          => max(1, (int) get_query_var('paged')),
    'meta_key'       => 'start',
    'orderby'        => 'meta_value',
    'order'          => 'ASC',
    'meta_query'     => [
        [
            'key'     => 'start',
            'value'   => wp_date('Ymd'),
            'compare' => '>=',
            'type'    => 'DATE',
        ],
    ],
]);
```

Four things have to line up silently: `meta_key` must match the `meta_query` key, `orderby => meta_value` breaks without `meta_key`, the date format has to match ACF's storage, and `wp_date()` vs `date()` decides whether events flip a day at midnight in the wrong timezone.

</details>

<details markdown="1">
<summary>⚓ After</summary>

**Controller**

```php linenums="1"
$events = Quartermaster::posts('event')
    ->status('publish')
    ->paged(12)
    ->whereMetaDate('start', '>=')
    ->orderByMeta('start', 'ASC')
    ->wpQuery();
```

`whereMetaDate()` defaults to today via timezone-aware `wp_date()` in ACF's `Ymd` format, and `orderByMeta()` sets `meta_key` and `orderby` together — the pair that's easiest to get wrong by hand. If you *do* set `orderby => meta_value` without a key, `explain()` warns you.

</details>

### 2. Optional filters

Filters that may or may not have a value — from an ACF field, a route param, a widget setting. Raw arrays force you to build conditionally.

<details open markdown="1">
<summary>😩 Before</summary>

**Controller**

```php linenums="1"
$args = [
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => 9,
];

$tax_query = [];

if (! empty($topic)) {
    $tax_query[] = [
        'taxonomy' => 'topic',
        'field'    => 'slug',
        'terms'    => $topic,
    ];
}

if (! empty($region)) {
    $tax_query[] = [
        'taxonomy' => 'region',
        'field'    => 'slug',
        'terms'    => $region,
    ];
}

if ($tax_query) {
    $args['tax_query'] = $tax_query;
}

if (! empty($exclude_ids)) {
    $args['post__not_in'] = $exclude_ids;
}

$posts = get_posts($args);
```

Most of the code is scaffolding around *maybe* having a value — and an accidental `'tax_query' => []` or `'post__not_in' => []` is a real bug (an empty `post__not_in` array changes nothing, but an empty *string* ID list can). The query's intent is buried.

</details>

<details markdown="1">
<summary>⚓ After</summary>

**Controller**

```php linenums="1"
$posts = Quartermaster::posts('post')
    ->status('publish')
    ->limit(9)
    ->whereTax('topic', $topic ?: null)
    ->whereTax('region', $region ?: null)
    ->excludeIds($exclude_ids)
    ->get();
```

`whereTax()` treats `null` and empty terms as "no filter", and `excludeIds([])` is a no-op — so optional values pass straight through and the chain reads as the query it is. No `if` scaffolding, no empty-clause bugs.

</details>

### 3. A filterable archive

URL-driven filtering — taxonomy facets, a numeric range, search — is where raw args sprawl fastest.

<details open markdown="1">
<summary>😩 Before</summary>

**Controller**

```php linenums="1"
$args = [
    'post_type'      => 'route',
    'post_status'    => 'publish',
    'posts_per_page' => 12,
    'paged'          => max(1, (int) get_query_var('paged')),
];

if ($shape = get_query_var('shape')) {
    $args['tax_query'][] = [
        'taxonomy' => 'route_shape',
        'field'    => 'slug',
        'terms'    => sanitize_text_field($shape),
    ];
}

if (($min = get_query_var('min_distance')) !== '') {
    $args['meta_query'][] = [
        'key'     => 'distance_miles',
        'value'   => (float) $min,
        'compare' => '>=',
        'type'    => 'NUMERIC',
    ];
}

if ($search = get_query_var('search')) {
    $args['s'] = sanitize_text_field($search);
}

$query = new WP_Query($args);
```

Every filter repeats the same ritual: read, check, sanitise, append. Each new facet grows the block, and it's easy to forget the sanitising step on just one of them.

</details>

<details markdown="1">
<summary>⚓ After</summary>

**Controller**

```php linenums="1"
use PressGang\Quartermaster\Bindings\Bind;

$query = Quartermaster::posts('route')
    ->status('publish')
    ->bindQueryVars([
        'paged'        => Bind::paged(),
        'shape'        => Bind::tax('route_shape'),
        'min_distance' => Bind::metaNum('distance_miles', '>='),
        'search'       => Bind::search(),
    ])
    ->paged(12)
    ->wpQuery();
```

Each binding reads, validates, sanitises, and skips-when-empty in one declaration — and `explain()` logs every binding attempt, including why one was skipped. Adding a facet is one line.

</details>

> [!TIP]
> Nothing was lost in translation: call `->toArgs()` on any of the "after" chains and you get back exactly the kind of array the "before" code built by hand. ⚓

---

## 🧠 Design Philosophy

Quartermaster is intentionally light-touch. Steady hands on the wheel, predictable seas ahead. 🚢

| Principle | Meaning |
|---|---|
| 🧱 WordPress-native | Every fluent method maps directly to real `WP_Query` / `WP_Term_Query` keys |
| 🫙 Zero side effects | `Quartermaster::posts()->toArgs()` returns `[]` — nothing gets smuggled in |
| 🎯 Opt-in only | Nothing changes unless you call a method |
| 🔌 Loosely coupled | No mutation of WordPress internals, no global state changes |
| 🌲 Timber-agnostic | Timber support is optional and runtime-guarded |
| 🧭 Explicit over magic | Sharp WP edges are documented, not hidden |

> [!WARNING]
> **Non-goals** — Quartermaster deliberately does **not** aim to replace `WP_Query`, act as an ORM, hide WordPress limitations (e.g. tax/meta OR logic), or infer defaults. If WordPress requires a specific argument shape, Quartermaster expects you to be explicit. No fog, no siren songs. 🧜‍♀️

---

## 🚀 Posts — Quick Start

`posts('event')` is a convenience seed — it only sets `post_type` and does not infer any other query args.

<details open markdown="1">
<summary>🔧 Build args</summary>

Build an args array without executing the query:

**Controller**

```php linenums="1"
use PressGang\Quartermaster\Quartermaster;

$args = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->paged(10)
    ->orderByMeta('start', 'ASC')
    ->search(get_query_var('s'))
    ->toArgs();

// $args is a plain WP_Query-compatible array — use it however you like
$query = new WP_Query($args);
```

</details>

<details markdown="1">
<summary>📋 Get posts</summary>

Execute the query and get posts in one step:

**Controller**

```php linenums="1"
$posts = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->limit(6)
    ->get();

// $posts is an array of WP_Post objects
```

</details>

<details markdown="1">
<summary>🔄 Full WP_Query</summary>

When you need the full `WP_Query` object (pagination metadata, found rows, loop state):

**Controller**

```php linenums="1"
$query = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->paged(12)
    ->wpQuery();

$posts      = $query->posts;
$total      = $query->found_posts;
$totalPages = $query->max_num_pages;
```

</details>

<details markdown="1">
<summary>🌲 Timber</summary>

Get Timber `PostQuery` objects directly — ideal for PressGang controllers:

**Controller**

```php linenums="1"
$posts = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->paged(12)
    ->timber();
```

> [!NOTE]
> Timber is optional and runtime-guarded. If Timber is unavailable, Quartermaster throws a clear `RuntimeException` rather than hard-coupling Timber into core.

</details>

<details markdown="1">
<summary>🪝 Apply to existing query</summary>

Modify an existing `WP_Query` in a `pre_get_posts` hook — scalar args are set directly, clause arrays (`tax_query`, `meta_query`, `date_query`) are merged with existing clauses:

**functions.php**

```php linenums="1"
add_action('pre_get_posts', function (WP_Query $query): void {
    if (! $query->is_main_query() || is_admin()) {
        return;
    }

    Quartermaster::posts('product')
        ->whereTax('product_visibility', ['exclude-from-catalog'], 'name', 'NOT IN')
        ->whereMetaExists('_price')
        ->applyTo($query);
});
```

> [!NOTE]
> `applyTo()` is a terminal — it does not return the builder. Clause arrays from multiple hooks compose safely because clauses are merged, not overwritten.

</details>

---

## 🪝 Query Hooks (`pre_get_posts`)

`applyTo()` lets you use the full Quartermaster API inside WordPress query hooks like `pre_get_posts`. Instead of creating a new query, it modifies an existing `WP_Query` in place.

<details open markdown="1">
<summary>Basic</summary>

**functions.php**

```php linenums="1"
use PressGang\Quartermaster\Quartermaster;

add_action('pre_get_posts', function (WP_Query $query): void {
    if (! $query->is_main_query() || is_admin()) {
        return;
    }

    Quartermaster::posts('product')
        ->status('publish')
        ->limit(12)
        ->applyTo($query);
});
```

</details>

<details markdown="1">
<summary>Merging clauses</summary>

Clause arrays (`tax_query`, `meta_query`, `date_query`) are **merged** with any clauses already on the query — they are never overwritten. This means multiple hooks can safely compose:

**functions.php**

```php linenums="1"
// Hook A: exclude hidden products
add_action('pre_get_posts', function (WP_Query $query): void {
    if (! $query->is_main_query() || ! is_post_type_archive('product')) {
        return;
    }

    Quartermaster::prepare()
        ->whereTax('product_visibility', ['exclude-from-catalog'], 'name', 'NOT IN')
        ->applyTo($query);
});

// Hook B: only show priced products
add_action('pre_get_posts', function (WP_Query $query): void {
    if (! $query->is_main_query() || ! is_post_type_archive('product')) {
        return;
    }

    Quartermaster::prepare()
        ->whereMetaExists('_price')
        ->whereMeta('_price', '', '!=')
        ->applyTo($query);
});

// Both tax_query and meta_query clauses are merged — not overwritten
```

</details>

<details markdown="1">
<summary>With conditionals</summary>

Combine `when()` and `applyTo()` for conditional hook logic:

**functions.php**

```php linenums="1"
add_action('pre_get_posts', function (WP_Query $query): void {
    if (! $query->is_main_query() || ! is_post_type_archive('event')) {
        return;
    }

    $isArchive = isset($_GET['archive']);

    Quartermaster::prepare()
        ->when($isArchive, fn ($q) =>
            $q->whereMetaDate('start', '<')->orderByMeta('start', 'DESC')
        )
        ->when(! $isArchive, fn ($q) =>
            $q->whereMetaDate('start', '>=')->orderByMeta('start', 'ASC')
        )
        ->applyTo($query);
});
```

</details>

> [!WARNING]
> `applyTo()` is a **void terminal** — it does not return the builder. If you need to inspect the args that were applied, hold a reference to the builder and call `explain()` separately.

> [!NOTE]
> **Relation precedence:** when merging clause arrays, the existing query's relation takes precedence over the builder's. If the query already has `relation => OR` on its `meta_query`, `applyTo()` will not overwrite it with `AND`. This ensures earlier hooks aren't silently overridden.

---

## 📌 Post Constraints

Filter by ID, parent, author, and status — all with type-safe integer handling.

<details open markdown="1">
<summary>IDs</summary>

**Controller**

```php linenums="1"
// Single post by ID
$q = Quartermaster::posts()->whereId(42);

// Multiple specific posts
$q = Quartermaster::posts()->whereInIds([10, 20, 30]);

// Exclude specific posts
$q = Quartermaster::posts('post')
    ->excludeIds([$stickyPost->ID])
    ->status('publish');
```

> [!NOTE]
> All ID methods filter non-integer values automatically and skip silently if the resulting list is empty. No invalid args, no broken queries.

</details>

<details markdown="1">
<summary>Parents</summary>

**Controller**

```php linenums="1"
// Direct children of a page
$children = Quartermaster::posts('page')
    ->whereParent($parentPage->ID)
    ->orderBy('menu_order', 'ASC')
    ->get();

// Children of multiple parents
$q = Quartermaster::posts('page')
    ->whereParentIn([10, 20, 30]);
```

</details>

<details markdown="1">
<summary>Authors</summary>

**Controller**

```php linenums="1"
// Posts by one author
$q = Quartermaster::posts()->whereAuthor($userId);

// Posts by multiple authors
$q = Quartermaster::posts()->whereAuthorIn([1, 5, 12]);

// Exclude authors
$q = Quartermaster::posts()
    ->whereAuthorNotIn([$botUserId])
    ->status('publish');
```

</details>

---

## 🔎 Meta Queries

Build `meta_query` clauses fluently — from simple key/value checks to complex nested conditions.

<details open markdown="1">
<summary>Basic</summary>

**Controller**

```php linenums="1"
// Exact match
$q = Quartermaster::posts('event')
    ->whereMeta('featured', '1');

// Numeric comparison
$q = Quartermaster::posts('product')
    ->whereMeta('price', 50, '>=', 'NUMERIC');

// Multiple AND conditions
$q = Quartermaster::posts('event')
    ->whereMeta('featured', '1')
    ->whereMeta('capacity', 0, '>', 'NUMERIC');
```

</details>

<details markdown="1">
<summary>OR conditions</summary>

**Controller**

```php linenums="1"
// Posts matching ANY of these conditions
$q = Quartermaster::posts('event')
    ->orWhereMeta('priority', 'high')
    ->orWhereMeta('featured', '1');
```

This sets `relation => OR` on the root meta query — matching posts where **either** condition is true.

</details>

<details markdown="1">
<summary>Dates</summary>

**Controller**

```php linenums="1"
// Upcoming events (meta date >= today)
$q = Quartermaster::posts('event')
    ->whereMetaDate('start', '>=')
    ->orderByMeta('start', 'ASC');

// Past events (meta date < today)
$q = Quartermaster::posts('event')
    ->whereMetaDate('start', '<')
    ->orderByMeta('start', 'DESC');

// Events after a specific date
$q = Quartermaster::posts('event')
    ->whereMetaDate('start', '>=', '20250601');
```

> [!NOTE]
> When no value is provided, `whereMetaDate()` uses today's date via WordPress's timezone-aware `wp_date()`. The default format is `Ymd` (ACF convention).

</details>

<details markdown="1">
<summary>Existence</summary>

**Controller**

```php linenums="1"
// Posts that HAVE a video URL set
$q = Quartermaster::posts('lesson')
    ->whereMetaExists('video_url');

// Posts that DON'T have a legacy field
$q = Quartermaster::posts('product')
    ->whereMetaNotExists('legacy_sku');

// Exclude by value, including posts where key doesn't exist
$q = Quartermaster::posts('event')
    ->whereMetaNot('cancelled', '1');
```

> [!NOTE]
> `whereMetaNot()` creates a smart nested OR sub-group: `(!= value OR NOT EXISTS)`. This catches posts where the key was never set — a common gotcha with raw `meta_query`.

</details>

<details markdown="1">
<summary>Page template</summary>

**Controller**

```php linenums="1"
// Pages assigned to a given page template
$q = Quartermaster::posts('page')
    ->status('publish')
    ->wherePageTemplate('page-templates/landing.php');
```

> [!NOTE]
> WordPress stores the selected template in the `_wp_page_template` meta key, so `wherePageTemplate()` is a shorthand for `whereMeta('_wp_page_template', $template)`. Pass the stored value: the template path relative to the theme, or the bare slug for file-less templates. Pages with no template selected store `default`.

</details>

<details markdown="1">
<summary>ACF serialized</summary>

**Controller**

```php linenums="1"
// Match ACF relationship/checkbox fields stored as serialized arrays
$q = Quartermaster::posts('team_member')
    ->whereMetaLikeAny('department_ids', ['15', '42', '99']);
```

Builds a nested OR group of `LIKE` clauses targeting ACF's serialization format. Each value is wrapped in double-quotes to match the stored representation.

For one related post, use `->whereMetaLikeAny('projects', [$post->ID])` instead
of manually constructing a quoted `LIKE` value. Pass raw values: the helper adds
the quotes. This targets serialized string IDs, not serialized integers or
arbitrary substrings. An empty array adds no constraint, so keep an explicit
guard when an empty selection must return no posts.

</details>

---

## 🏷️ Taxonomy Queries

**Controller**

```php linenums="1"
// Posts in a specific category (by slug)
$q = Quartermaster::posts('post')
    ->whereTax('category', 'news');

// Posts tagged with any of several tags
$q = Quartermaster::posts('post')
    ->whereTax('post_tag', ['php', 'wordpress', 'timber']);

// Posts in a category AND with a specific tag
$q = Quartermaster::posts('post')
    ->whereTax('category', 'tutorials')
    ->whereTax('post_tag', 'advanced');

// Query by term ID instead of slug
$q = Quartermaster::posts('product')
    ->whereTax('product_cat', [12, 34], 'term_id');

// Exclude a taxonomy term
$q = Quartermaster::posts('post')
    ->whereTax('category', 'uncategorized', 'slug', 'NOT IN');

// OR relation between clauses — in EITHER category
$q = Quartermaster::posts('post')
    ->whereTax('category', 'news')
    ->orWhereTax('category', 'events');
```

Multiple `whereTax()` calls combine as AND; the first `orWhereTax()` switches the relation to OR (mirroring `orWhereMeta()`).

### Optional filters — no `when()` wrappers needed

`whereTax()` treats `null` and empty terms as "no filter": the builder is simply left unchanged. So values that may or may not be present pass straight through:

**Controller**

```php linenums="1"
// $topic comes from a query var, an ACF field, a route param... or not at all.
$q = Quartermaster::posts('post')
    ->whereTax('topic', $topic ?: null)
    ->whereTax('region', $region ?: null);
```

The `?: null` matters when the source hands you `false` (Twig often does) — `false` isn't a term, `null` is a no-op. `excludeIds([])` is likewise a no-op, so plucked ID lists can be passed unconditionally. Save `when()` for genuine conditional *logic*, not optional values.

---

## 📅 Date Queries

**Controller**

```php linenums="1"
// Posts published after a date
$q = Quartermaster::posts()
    ->whereDateAfter('2025-01-01');

// Posts published before a date
$q = Quartermaster::posts()
    ->whereDateBefore('2024-12-31');

// Posts in a date range
$q = Quartermaster::posts()
    ->whereDateAfter('2025-01-01')
    ->whereDateBefore('2025-06-30');

// Raw date clause for full WordPress date_query power
$q = Quartermaster::posts()
    ->whereDate(['year' => 2025, 'monthnum' => 6]);
```

---

## 📄 Pagination and Performance

<details open markdown="1">
<summary>Pagination</summary>

**Controller**

```php linenums="1"
// Standard pagination — reads current page from query vars
$q = Quartermaster::posts('event')
    ->status('publish')
    ->paged(12);

// Fixed limit without pagination context
$featured = Quartermaster::posts('post')
    ->whereMeta('featured', '1')
    ->limit(3)
    ->get();

// Fetch ALL matching posts
$allEvents = Quartermaster::posts('event')
    ->status('publish')
    ->all()
    ->get();
```

`all()` sets `posts_per_page=-1`, sets `nopaging=true` and removes `paged`.
`limit(-1)` only changes `posts_per_page`. Prefer `all()` for intentionally
unpaginated post queries; check pagination before changing an existing chain.
This helper is not available on the terms builder.

</details>

<details markdown="1">
<summary>Performance flags</summary>

**Controller**

```php linenums="1"
// Skip SQL_CALC_FOUND_ROWS when you don't need total count
$q = Quartermaster::posts('post')
    ->noFoundRows()
    ->limit(5);

// Return IDs only for maximum performance
$ids = Quartermaster::posts('event')
    ->idsOnly()
    ->status('publish')
    ->get();

// Ignore sticky posts — prevent them being prepended to results
$q = Quartermaster::posts('post')
    ->ignoreStickyPosts()
    ->status('publish');

// Control cache priming
$q = Quartermaster::posts('post')
    ->withMetaCache(false)   // Skip meta cache priming
    ->withTermCache(false);  // Skip term cache priming
```

> [!NOTE]
> Use `noFoundRows()` and `idsOnly()` when you don't need the full post objects or pagination counts. These can significantly reduce query overhead on high-traffic pages.

</details>

### First match

When you only need one post, `first()` returns it directly, or `null` when nothing matches. It runs on a copy of the builder with `posts_per_page = 1` and `no_found_rows = true`, and ignores any `paged` state, so the builder is left untouched.

**Controller**

```php linenums="1"
$landing = Quartermaster::posts('page')
    ->status('publish')
    ->wherePageTemplate('page-templates/landing.php')
    ->first();
```

> [!NOTE]
> Like `toArray()`, `first()` returns a `Timber\Post` when Timber is available and a `WP_Post` otherwise.

---

## ↕️ Ordering

<details open markdown="1">
<summary>Basic</summary>

**Controller**

```php linenums="1"
// Order by date (descending is default)
$q = Quartermaster::posts()->orderBy('date', 'DESC');

// Shorthand
$q = Quartermaster::posts()->orderByDesc('date');
$q = Quartermaster::posts()->orderByAsc('title');

// Order by menu order
$q = Quartermaster::posts('page')->orderBy('menu_order', 'ASC');
```

</details>

<details markdown="1">
<summary>Meta ordering</summary>

**Controller**

```php linenums="1"
// Order by meta value (string comparison)
$q = Quartermaster::posts('event')
    ->orderByMeta('start', 'ASC');

// Shorthand
$q = Quartermaster::posts('event')
    ->orderByMetaAsc('start');

// Numeric meta ordering (for prices, distances, etc.)
$q = Quartermaster::posts('product')
    ->orderByMetaNumericDesc('price');
```

</details>

> [!NOTE]
> Ordering direction is strict: only `ASC` and `DESC` are accepted. Invalid values are normalised to the method default and surfaced as a warning in `explain()`.

---

## 🔍 Search

<details open markdown="1">
<summary>Basic search</summary>

**Controller**

```php linenums="1"
// Set the search term — sanitised with sanitize_text_field()
$q = Quartermaster::posts('post')
    ->search(get_query_var('s'))
    ->status('publish')
    ->paged(12);

// null/empty values are ignored — no `s` arg is set
$q = Quartermaster::posts('post')->search(null);
```

</details>

<details markdown="1">
<summary>Relevanssi</summary>

**Controller**

```php linenums="1"
// Set the search term and enable Relevanssi integration
$q = Quartermaster::posts('post')
    ->relevanssi(get_query_var('s'))
    ->status('publish')
    ->paged(12);

// Sets both `s` and `relevanssi = true` so the Relevanssi plugin intercepts the query.
// Empty/null values are ignored — neither `s` nor `relevanssi` are set.
```

> [!WARNING]
> `relevanssi()` requires the [Relevanssi](https://www.relevanssi.com/) plugin to be active. Without it, the `relevanssi` arg is ignored by WordPress and the query falls back to default search.

</details>

---

## 🏷️ Terms — Quick Start

Quartermaster also provides a fluent builder for `WP_Term_Query` via `Quartermaster::terms()`.

<details open markdown="1">
<summary>Basic</summary>

**Controller**

```php linenums="1"
$terms = Quartermaster::terms('category')
    ->hideEmpty()
    ->orderBy('name')
    ->limit(20)
    ->get();
```

</details>

<details markdown="1">
<summary>Scoped to a post</summary>

**Controller**

```php linenums="1"
// Terms attached to a specific post
$tags = Quartermaster::terms('post_tag')
    ->objectIds($post->ID)
    ->get();
```

</details>

<details markdown="1">
<summary>Scoped to a post type</summary>

**Controller**

```php linenums="1"
// Only categories actually used by published 'event' posts
$categories = Quartermaster::terms('category')
    ->forPostType('event')
    ->hideEmpty()
    ->orderBy('name')
    ->get();
```

> [!NOTE]
> `forPostType()` bridges a gap in `WP_Term_Query` — WordPress doesn't natively support scoping terms by post type. Under the hood it queries published post IDs for the given type and passes them as `object_ids`.

</details>

<details markdown="1">
<summary>Hierarchical</summary>

**Controller**

```php linenums="1"
// All descendants of a parent term
$children = Quartermaster::terms('category')
    ->childOf(5)
    ->excludeTree(12)
    ->get();

// Leaf categories only (no children)
$leaves = Quartermaster::terms('category')
    ->childless()
    ->get();

// Direct children of a parent
$directChildren = Quartermaster::terms('category')
    ->parent(5)
    ->get();
```

</details>

<details markdown="1">
<summary>Find by slug/name</summary>

**Controller**

```php linenums="1"
// Find terms by slug
$genres = Quartermaster::terms('genre')
    ->slug(['rock', 'jazz'])
    ->hideEmpty(false)
    ->get();

// Find terms by name
$terms = Quartermaster::terms('category')
    ->name('Tutorials')
    ->get();

// Return IDs only
$ids = Quartermaster::terms('category')
    ->fields('ids')
    ->get();
```

</details>

<details markdown="1">
<summary>🌲 Timber</summary>

**Controller**

```php linenums="1"
$timberTerms = Quartermaster::terms('category')
    ->hideEmpty()
    ->orderBy('name')
    ->timber();

// Returns array of Timber\Term objects
```

With the [term-filter fix](https://github.com/pressgang-wp/pressgang-quartermaster/pull/1)
(commit `49d5787` or a descendant), the term `timber()` terminal fetches through
WordPress `get_terms()` and converts each term individually. It preserves final
result filters, plugin ordering and empty results, while retaining Timber class
mapping. Scalar field projections retain their values and keys; invalid
taxonomies and unsupported count results raise `RuntimeException`.

Check the installed dependency revision before relying on this behaviour. Older
versions query through Timber directly and may bypass a plugin's final term
ordering filter. Avoid `Timber::get_terms([])` as a conversion shortcut: on
Timber 2.5.1 an empty list is interpreted as a query.

</details>

<details markdown="1">
<summary>Pagination</summary>

**Controller**

```php linenums="1"
// Paginate terms manually
$terms = Quartermaster::terms('category')
    ->page(2, 10)   // page 2, 10 per page
    ->get();

// Or set limit and offset directly
$terms = Quartermaster::terms('category')
    ->limit(10)
    ->offset(20)
    ->get();
```

</details>

---

## 🔗 Binding Query Vars

One of Quartermaster's most powerful features — bind URL query parameters directly to query clauses. Perfect for archive filtering, search pages, and faceted navigation.

> [!NOTE]
> Nothing reads query vars unless you explicitly call `bindQueryVars()`. No smuggling, no hidden defaults.

```mermaid
graph LR
    A["🌐 URL query vars"] --> B["bindQueryVars()"]
    B --> C["🔗 Bind / Binder"]
    C --> D["⚓ Quartermaster args"]
```

Two styles are supported — both compile to the same binding map.

<details open markdown="1">
<summary>Map style (Bind::*)</summary>

**Controller**

```php linenums="1"
use PressGang\Quartermaster\Bindings\Bind;
use PressGang\Quartermaster\Quartermaster;

$q = Quartermaster::posts('route')->bindQueryVars([
    'paged'          => Bind::paged(),
    'orderby'        => Bind::orderBy('date', 'DESC', ['title' => 'ASC']),
    'shape'          => Bind::tax('route_shape'),
    'difficulty'     => Bind::tax('route_difficulty'),
    'min_distance'   => Bind::metaNum('distance_miles', '>='),
    'max_distance'   => Bind::metaNum('distance_miles', '<='),
    'search'         => Bind::search(),
]);
```

</details>

<details markdown="1">
<summary>Fluent style (Binder)</summary>

**Controller**

```php linenums="1"
use PressGang\Quartermaster\Bindings\Binder;
use PressGang\Quartermaster\Quartermaster;

$q = Quartermaster::posts('route')->bindQueryVars(function (Binder $b): void {
    $b->paged();
    $b->orderBy('orderby', 'date', 'DESC', ['title' => 'ASC']);
    $b->tax('district');                           // district -> district
    $b->tax('shape', 'route_shape');               // shape -> route_shape
    $b->tax('difficulty', 'route_difficulty');
    $b->metaNum('min_distance')->to('distance_miles', '>=');
    $b->metaNum('max_distance')->to('distance_miles', '<=');
    $b->search('search');
});
```

> [!NOTE]
> If no taxonomy is provided, Binder assumes the taxonomy name matches the query var key.

</details>

### Available bindings

| Binding | Purpose | Empty handling |
|---|---|---|
| `Bind::paged()` | Pagination from query var | Skips if ≤ 0 |
| `Bind::tax()` | Taxonomy filter | Skips if empty or null |
| `Bind::orderBy()` | Sort field + direction with per-field overrides | Falls back to default |
| `Bind::metaNum()` | Numeric meta comparison | Skips if null or empty |
| `Bind::search()` | Search query | Skips if empty; sanitised |
| `Bind::relevanssi()` | Relevanssi-aware search (requires [Relevanssi](https://www.relevanssi.com/)) | Skips if empty; sanitised |

> [!TIP]
> Every binding attempt is logged in `explain()` output — including whether it was applied, skipped, and why. Bound values are redacted for safety; only type shapes are shown.

---

## 🗓️ Common Pattern: Meta Date vs Today

Filtering by a meta date (e.g. upcoming vs past events) is a very common WordPress pattern:

**Controller**

```php linenums="1"
$isArchive = isset($_GET['archive']);

$q = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->whereMetaDate('start', $isArchive ? '<' : '>=')
    ->orderByMeta('start', $isArchive ? 'DESC' : 'ASC');
```

This keeps intent explicit — `whereMetaDate(...)` adds a `meta_query` DATE clause while `orderByMeta(...)` controls ordering separately. No hidden assumptions. No barnacles. ⚓

---

## 🔀 Conditional Queries

`when()`, `unless()`, and `tap()` keep fluent chains readable without introducing magic or hidden state. None of them read globals or add defaults.

<details open markdown="1">
<summary>when()</summary>

Runs a closure when the condition is true:

**Controller**

```php linenums="1"
$q = Quartermaster::posts('event')
    ->when($isArchive, fn ($q) =>
        $q->whereMetaDate('start', '<')->orderByMeta('start', 'DESC')
    )
    ->when(! $isArchive, fn ($q) =>
        $q->whereMetaDate('start', '>=')->orderByMeta('start', 'ASC')
    );
```

Or with an else clause — cleaner when conditions are binary:

**Controller**

```php
$q = Quartermaster::posts('event')
    ->when(
        $isArchive,
        fn ($q) => $q->orderBy('date', 'DESC'),
        fn ($q) => $q->orderBy('date', 'ASC'),
    );
```

</details>

<details markdown="1">
<summary>unless()</summary>

Inverse of `when()` — `unless($x)` is `when(!$x)`:

**Controller**

```php linenums="1"
$q = Quartermaster::posts('event')
    ->unless($isArchive, fn ($q) =>
        $q->whereMetaDate('start', '>=')->orderByMeta('start', 'ASC')
    );
```

</details>

<details markdown="1">
<summary>tap()</summary>

Always runs a closure, for builder-level logic without breaking the chain:

**Controller**

```php linenums="1"
$q = Quartermaster::posts('event')
    ->tap(function ($q) use ($debug) {
        if ($debug) {
            $q->noFoundRows();
        }
    })
    ->when(!empty($authorIds), fn ($q) => $q->whereAuthorIn($authorIds))
    ->status('publish')
    ->paged(25);
```

</details>

> [!NOTE]
> All three are recorded in `explain()` for debuggability.

---

## 🔌 Macros

Macros let you register project-specific fluent methods without bloating the core API. They are opt-in — use them for patterns that repeat across your project.

**functions.php or Service Provider**

```php linenums="1"
Quartermaster::macro('orderByMenuOrder', function (string $dir = 'ASC') {
    return $this->orderBy('menu_order', $dir);
});

Quartermaster::macro('published', function () {
    return $this->status('publish');
});

// Now use them anywhere
$posts = Quartermaster::posts('page')
    ->published()
    ->orderByMenuOrder()
    ->get();
```

> [!WARNING]
> Macros should call existing Quartermaster methods — avoid mutating internal args directly. Macro invocations are recorded in `explain()` as `macro:<name>` for debuggability.

Both builders (`Quartermaster` and `TermsBuilder`) support macros independently. Use `flushMacros()` in tests to clean up.

---

## 🪝 Escape Hatch: `tapArgs()`

When you need to set an arg that Quartermaster doesn't have a dedicated method for, use `tapArgs()` to manipulate the raw args array while preserving the fluent chain:

**Controller**

```php linenums="1"
$q = Quartermaster::posts('event')
    ->status('publish')
    ->tapArgs(fn (array $args) => array_merge($args, [
        'cache_results' => false,
        'suppress_filters' => true,
    ]));
```

> [!NOTE]
> The callback receives the current args array and must return the full replacement array. `tapArgs()` is recorded in `explain()` for debuggability.

---

## 🔍 Debugging and Introspection

<details open markdown="1">
<summary>toArgs()</summary>

Inspect the generated WordPress args array at any point in the chain:

**Controller**

```php
$args = Quartermaster::posts()
    ->postType('event')
    ->status('publish')
    ->whereMeta('featured', '1')
    ->toArgs();

// array(3) {
//   'post_type'   => 'event',
//   'post_status' => 'publish',
//   'meta_query'  => [['key' => 'featured', 'value' => '1', 'compare' => '=']]
// }
```

</details>

<details markdown="1">
<summary>explain()</summary>

Inspect args **plus** the full call history, warnings, and binding log:

**Controller**

```php
$info = Quartermaster::posts()
    ->postType('event')
    ->orderBy('meta_value')  // ← no meta_key set!
    ->explain();

// $info['args']     → final WP_Query args
// $info['applied']  → [['name' => 'postType', 'params' => ['event']], ...]
// $info['warnings'] → ['Using orderby=meta_value without meta_key will produce unreliable ordering.']
```

When `bindQueryVars()` has been used, `explain()` also includes a `bindings` array showing each binding attempt — whether it was applied, skipped (and why), with values safely redacted.

</details>

> [!TIP]
> `explain()` is perfect for code reviews, debugging, and making sure your queries do exactly what you intend. Think of it as the ship's manifest — every item accounted for. 🧭

### Smart warnings

Quartermaster automatically detects common gotchas:

| Warning | Trigger |
|---|---|
| Unreliable ordering | `orderby=meta_value` without `meta_key` set |
| Pagination ignored | `posts_per_page=-1` with `paged` set |
| Hidden empty terms | `hide_empty` not explicitly set on term queries |

---

## 📖 Method Reference

<details markdown="1">
<summary><strong>🚢 Bootstrap</strong></summary>

| Method | Description |
|---|---|
| `Quartermaster::posts($postType?)` | Start a new post query builder |
| `Quartermaster::terms($taxonomy?)` | Start a new term query builder |
| `Quartermaster::prepare($postType?)` | Compatibility alias for `posts()` |

</details>

<details markdown="1">
<summary><strong>📌 Post Constraints</strong></summary>

| Method | Sets |
|---|---|
| `postType(string\|array)` | `post_type` |
| `status(string)` | `post_status` |
| `whereId(int)` | `p` |
| `whereInIds(array)` | `post__in` |
| `excludeIds(array)` | `post__not_in` |
| `whereParent(int)` | `post_parent` |
| `whereParentIn(array)` | `post_parent__in` |
| `whereAuthor(int)` | `author` |
| `whereAuthorIn(array)` | `author__in` |
| `whereAuthorNotIn(array)` | `author__not_in` |

</details>

<details markdown="1">
<summary><strong>🔎 Meta Queries</strong></summary>

| Method | Description |
|---|---|
| `whereMeta($key, $value, $compare?, $type?)` | AND meta clause |
| `orWhereMeta($key, $value, $compare?, $type?)` | OR meta clause |
| `whereMetaNot($key, $value)` | Exclude by value (handles NOT EXISTS) |
| `whereMetaDate($key, $operator, $value?, $format?)` | Date comparison (defaults to today) |
| `whereMetaExists($key)` | Key exists check |
| `whereMetaNotExists($key)` | Key does not exist check |
| `wherePageTemplate($template)` | Match pages by `_wp_page_template` |
| `whereMetaLikeAny($key, $values)` | Match serialized ACF fields |

</details>

<details markdown="1">
<summary><strong>🏷️ Taxonomy Queries</strong></summary>

| Method | Description |
|---|---|
| `whereTax($taxonomy, $terms, $field?, $operator?)` | Taxonomy query clause (AND) |
| `orWhereTax($taxonomy, $terms, $field?, $operator?)` | Taxonomy query clause under an OR relation |

Field defaults to `slug`. Operator defaults to `IN`. Multiple `whereTax()` calls produce an AND relation; the first `orWhereTax()` switches it to OR. Null or empty `$terms` leave the builder unchanged, so optional filters can be passed directly (`->whereTax('topic', $topic ?: null)`).

</details>

<details markdown="1">
<summary><strong>📅 Date Queries</strong></summary>

| Method | Description |
|---|---|
| `whereDate(array)` | Raw WordPress date_query clause |
| `whereDateAfter(string\|array, $inclusive?)` | Published after date |
| `whereDateBefore(string\|array, $inclusive?)` | Published before date |

</details>

<details markdown="1">
<summary><strong>↕️ Ordering</strong></summary>

| Method | Description |
|---|---|
| `orderBy($orderby, $order?)` | Set order field and direction |
| `orderByAsc($orderby)` / `orderByDesc($orderby)` | Shorthand |
| `orderByMeta($key, $order?, $type?)` | Order by meta value |
| `orderByMetaAsc($key)` / `orderByMetaDesc($key)` | Shorthand meta ordering |
| `orderByMetaNumeric($key, $order?)` | Order by numeric meta |
| `orderByMetaNumericAsc($key)` / `orderByMetaNumericDesc($key)` | Shorthand |

</details>

<details markdown="1">
<summary><strong>🔍 Search</strong></summary>

| Method | Description |
|---|---|
| `search(string\|null)` | Set search term (`s`); sanitised, null/empty ignored |
| `relevanssi(string\|null)` | Search with Relevanssi (`s` + `relevanssi = true`); requires [Relevanssi](https://www.relevanssi.com/) |

</details>

<details markdown="1">
<summary><strong>📄 Pagination and Performance</strong></summary>

| Method | Description |
|---|---|
| `paged($perPage?, $page?)` | Paginate (reads current page from query vars) |
| `limit(int)` | Fixed result count |
| `all()` | Fetch all (`posts_per_page=-1`, `nopaging=true`) |
| `noFoundRows()` | Skip `SQL_CALC_FOUND_ROWS` |
| `idsOnly()` | Return IDs only (`fields='ids'`) |
| `withMetaCache(bool)` | Toggle meta cache priming |
| `withTermCache(bool)` | Toggle term cache priming |
| `ignoreStickyPosts()` | Prevent sticky posts being prepended |

</details>

<details markdown="1">
<summary><strong>🔀 Conditionals and Hooks</strong></summary>

| Method | Description |
|---|---|
| `when($condition, $then, $else?)` | Conditional closure |
| `unless($condition, $then, $else?)` | Inverse conditional |
| `tap($callback)` | Always-run closure |
| `tapArgs($callback)` | Raw args manipulation |

</details>

<details markdown="1">
<summary><strong>🔌 Macros</strong></summary>

| Method | Description |
|---|---|
| `macro($name, $callable)` | Register a named macro |
| `hasMacro($name)` | Check if macro is registered |
| `flushMacros()` | Remove all macros (for tests) |

</details>

<details markdown="1">
<summary><strong>🔗 Query-Var Binding</strong></summary>

| Method | Description |
|---|---|
| `bindQueryVars($bindings, $source?)` | Bind URL query vars to query clauses |
| `Bind::paged()` | Pagination binding |
| `Bind::tax($taxonomy, $field?, $operator?)` | Taxonomy binding |
| `Bind::orderBy($default, $dir, $overrides?)` | Order binding with per-field overrides |
| `Bind::metaNum($key, $compare)` | Numeric meta binding |
| `Bind::search()` | Search term binding |
| `Bind::relevanssi()` | Relevanssi-aware search binding (requires [Relevanssi](https://www.relevanssi.com/)) |

</details>

<details markdown="1">
<summary><strong>🔍 Introspection</strong></summary>

| Method | Returns |
|---|---|
| `toArgs()` | `array<string, mixed>` — raw WP_Query args |
| `explain()` | `array{args, applied, warnings, bindings?}` |

</details>

<details markdown="1">
<summary><strong>🏁 Terminals</strong></summary>

| Method | Returns |
|---|---|
| `get()` | `WP_Post[]` — execute and return posts |
| `toArray()` | `array` — smart Timber/WP detection |
| `first()` | `Timber\Post\|WP_Post\|null` — first match, builder unchanged |
| `wpQuery()` | `WP_Query` — full query object |
| `timber()` | `Timber\PostQuery` — Timber post collection |
| `applyTo($query)` | `void` — modify existing `WP_Query` in place (for `pre_get_posts`) |

</details>

<details markdown="1">
<summary><strong>🏷️ Terms Builder</strong></summary>

| Method | Description |
|---|---|
| `taxonomy(string\|array)` | Set taxonomy |
| `objectIds(int\|array)` | Scope to specific post(s) |
| `forPostType(string)` | Scope terms to a post type (via `object_ids`) |
| `hideEmpty(bool)` | Hide/show empty terms |
| `slug(string\|array)` | Filter by slug |
| `name(string\|array)` | Filter by name |
| `fields(string)` | Control return fields (`ids`, `names`, `slugs`, `count`, etc.) |
| `include(array)` / `exclude(array)` | Include/exclude term IDs |
| `excludeTree(int\|array)` | Exclude entire term branches |
| `parent(int)` | Direct children only |
| `childOf(int)` | All descendants |
| `childless(bool)` | Leaf terms only |
| `search(string)` | Search terms |
| `limit(int)` / `offset(int)` | Limit and offset |
| `page(int, int)` | Convenience pagination |
| `orderBy(string, string)` | Order terms |
| `whereMeta()` / `orWhereMeta()` | Term meta queries |
| `whereMetaExists($key)` / `whereMetaNotExists($key)` | Valueless term metadata existence checks |
| `get()` | Execute and return terms |
| `timber()` | Execute and return `Timber\Term[]` |

</details>

---

## 🔗 Links

- [GitHub: pressgang-wp/quartermaster](https://github.com/pressgang-wp/pressgang-quartermaster)
- [Packagist: pressgang-wp/quartermaster](https://packagist.org/packages/pressgang-wp/quartermaster)

Smooth seas and predictable queries. Happy sailing. ⚓🚢

## Alternative serialized relationship fields

```php
$query = Quartermaster::posts('research-project')
    ->whereMetaLikeAny('other_arc_staff', [$post->ID])
    ->orWhereMetaLikeAny('arc_lead', [$post->ID]);
```

`orWhereMetaLikeAny()` accepts raw values and shares the existing serialized-string
quoting. Empty arrays leave the query unchanged. Like `orWhereMeta()`, it forces
the root meta relation to OR, including previous clauses; later `whereMeta()` calls
retain that relation. For `required AND (A OR B)`, use an explicitly nested seed
array. Prefer seed arrays for fixed arguments and `tapArgs()` for transformations
of an existing query.

When migrating search queries, compare empty searches as well as populated ones.
`relevanssi('')` leaves arguments unchanged: it does not enable Relevanssi or set
`s`. Preserve explicit empty-search seed arguments if the plugin changes results
or ordering for that state. `paged(paged: $page)` also sets the WordPress page size.

## Explicit empty input

```php
$publications = Quartermaster::posts('publication')
    ->relevanssi($search, allowEmpty: true)
    ->paged(paged: $page);

$staff = Quartermaster::posts('staff-member')
    ->all()
    ->whereTax('research-team', $teamIds, 'term_id', allowEmpty: true)
    ->excludeIds([$post->ID]);
```

Use the optional `allowEmpty` flag when emptiness is meaningful. Relevanssi sets
an explicit sanitized empty `s` and enables its flag, replacing any prior search;
null leaves the search unchanged. Both `Binder::relevanssi()` and
`Bind::relevanssi()` support the option and skip missing/null query-var values unless an explicit default is supplied.

For `whereTax()` and `orWhereTax()`, the option retains an empty native taxonomy
clause. Empty `IN` returns no posts; empty `NOT IN` excludes nothing. This removes
the need for raw arrays for required empty relationships. Optional filters retain
their existing skip-empty behaviour when the flag is omitted. No plugin is
installed or index managed by these helpers.

## Fluent term metadata ordering

```php
$themes = Quartermaster::terms('research-theme')
    ->hideEmpty(false)
    ->orderByMetaNumeric('sort_order')
    ->timber();
```

Terms now support `orderByMeta($key, $order = 'ASC', $metaType = 'CHAR')` and
`orderByMetaNumeric($key, $order = 'ASC')`, matching the post-builder vocabulary.
These replace raw `meta_key`/`orderby` seed arguments. Other constraints remain
intact, and the normal WordPress-backed terminal preserves final term filters.
WordPress excludes terms without the selected metadata key; verify membership
when replacing an in-memory sort. Invalid directions use the existing ASC
fallback and warning.

### Search binding defaults and input handling

```php
$query = Quartermaster::posts('research-project')
    ->bindQueryVars(function (Binder $bindings): void {
        $bindings->relevanssi('project-search', allowEmpty: true, default: '');
    });
```

`Bind::search()` / `Binder::search()` accept `?string $default = null`;
`Bind::relevanssi()` / `Binder::relevanssi()` accept it after `allowEmpty`.
A default applies only to missing/null values. An explicit empty string never
uses the default. Without a default, missing/null values leave the query unchanged.
Use `allowEmpty: true, default: ''` to enable Relevanssi even without a search term.
This deliberately opts into an empty search; it does not install or index Relevanssi.

Scalar inputs are converted to strings; arrays, objects and resources are skipped
without applying the default or replacing an existing search. Sanitization belongs
to the search builder: `sanitize_text_field()` in WordPress, trimming otherwise.
Do not duplicate it around bindings. Bindings do not execute queries or escape
HTML output; keep contextual escaping in templates.

Never automatically URL-decode query variables. PHP already decodes GET values;
decoding again corrupts literal plus signs such as `C++`. WordPress sanitization
strips percent-encoded characters; Quartermaster retains that established behaviour.
See [PHP's urldecode guidance](https://www.php.net/manual/en/function.urldecode.php)
and [WordPress sanitization](https://developer.wordpress.org/reference/functions/sanitize_text_field/).
Use custom preparation only for a documented source encoding, before sanitization.

### Term metadata existence

```php
$terms = Quartermaster::terms('category')
    ->whereMetaExists('image')
    ->whereMeta('image', '', '!=')
    ->get();
```

Use `whereMetaNotExists('hidden')` to require an absent key. Both helpers omit
`value` and `type`, matching the post builder. A generic `whereMeta()` call with
`EXISTS` and a value (including null) does not have the same WordPress semantics.
