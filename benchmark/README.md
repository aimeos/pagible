# Pagible Benchmark

Performance benchmarks for [PagibleAI CMS](https://pagible.com) development. They seed a separate tenant with generated pages, elements and files and measure the core models, GraphQL, JSON:API, MCP, search and theme rendering.

> **Warning:** The benchmarks write to and delete from the CMS database configured in your application. Never run them against a database containing production data.

## Installation

The package requires the full `aimeos/pagible` package. Install it as development dependency:

```bash
composer require --dev aimeos/pagible-benchmark
```

This package is part of the [PagibleAI CMS monorepo](https://github.com/aimeos/pagible).

## Commands

### cms:benchmark

Seeds or removes the benchmark data and runs all benchmarks of the installed packages.

```bash
php artisan cms:benchmark --domain=bench.localhost --seed [options]
php artisan cms:benchmark --domain=bench.localhost [options]
php artisan cms:benchmark --domain=bench.localhost --unseed [options]
```

Seeding generates the pages with a German translation for every second page and rebuilds the search index afterwards.

Each benchmark prints one line with the minimum, maximum, average, median and 90th percentile time of all iterations and the peak memory usage. Use `-v` to add the timings of each SQL query, `-vv` to also show the SQL statements and `-vvv` for their query plans.

The single benchmarks can be run separately. They require the data seeded by `cms:benchmark --seed` and stop with an error otherwise:

| Command | Benchmarks | Supported options |
|---------|------------|-------------------|
| `cms:benchmark` | All of the installed packages | all options below |
| `cms:benchmark:core` | Core models | `--tenant`, `--domain`, `--tries`, `--unseed`, `--force` |
| `cms:benchmark:graphql` | GraphQL mutations | `--tenant`, `--domain`, `--tries`, `--force` |
| `cms:benchmark:jsonapi` | JSON:API requests | `--tenant`, `--domain`, `--tries`, `--force` |
| `cms:benchmark:mcp` | MCP tools | `--tenant`, `--domain`, `--tries`, `--force` |
| `cms:benchmark:search` | Search index | `--tenant`, `--domain`, `--tries`, `--seed`, `--unseed`, `--force` |
| `cms:benchmark:theme` | Theme rendering | `--tenant`, `--domain`, `--tries`, `--force` |

`cms:benchmark:search --seed` indexes the benchmark data first and `cms:benchmark:search --unseed` removes the search index data. As only the core and search benchmarks support `--unseed`, `cms:benchmark --unseed` only runs these two.

On MySQL, removing the benchmark data in bulk can hang because of misestimated index statistics. Start the server with `--eq-range-index-dive-limit=1` (or set `eq_range_index_dive_limit=1`) before running `--unseed`.

| Option | Default | Description |
|--------|---------|-------------|
| `--tenant` | `benchmark` | Tenant ID |
| `--domain` | | Domain name, required |
| `--seed` | | Seed and index benchmark data, then exit |
| `--pages` | `10000` | Number of pages to generate |
| `--tries` | `100` | Iterations per benchmark |
| `--chunk` | `50` | Rows per bulk insert batch |
| `--unseed` | | Remove benchmark data and exit |
| `--force` | | Run in production |

## License

[MIT](LICENSE)
