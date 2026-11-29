# SQL Server — schema and migration rules

SQL Server differs from MySQL in ways that break migrations written by habit. Details and
sources: `references/sqlserver-docker.md`.

## Columns

| Need | Laravel | SQL Server gets | Why |
|---|---|---|---|
| Money | `bigInteger('price_agorot')` | `bigint` | `rules/money.md`. Never `MONEY`, never float |
| Percent | `integer('basis_points')` | `int` | |
| Text | `string('name', 200)` | `nvarchar(200)` | Unicode, so Hebrew works with no collation setup |
| Order-tree PK | `ulid('id')->primary()` | `nchar(26)` | time-ordered, so clustered inserts stay append-mostly |
| Timestamp | `timestamps(3)`, `dateTime('x', 3)` | `datetime2(3)` | precision 0 gives legacy `datetime`; 3 matches Laravel's `Y-m-d H:i:s.v` |
| Catalog PK | `id()` | `bigint identity` | |
| Enum | `string('status', 20)` + PHP backed enum cast | `nvarchar(20)` | no native enum type |
| JSON | `json('conditions')` | `nvarchar(max)` | no native JSON type; validate in PHP |

Give every string column an explicit length. `nvarchar(max)` can't be indexed.

## Reading numbers back

pdo_sqlsrv returns **every column as a string**: `bigint`, `int` and `bit` alike. With
`strict_types`, passing `"8490"` to an `int` DTO parameter throws a `TypeError`. So:

- Building a DTO from a query-builder row: cast each numeric column explicitly, `(int) $row->price_agorot`,
  `(bool) $row->is_active`.
- Eloquent models: list numeric columns in `casts()` (`'price_agorot' => 'integer'`).
- `PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE` is deliberately off. It converts `int`/`bit` but leaves
  `bigint` (every id and amount) as a string, which is a half-rule that hides the problem.

## Foreign keys and the multiple-cascade-paths trap

SQL Server rejects a schema where two cascade paths reach the same table (error 1785).

- Cascade deletes **only to rows their parent owns**: down the order tree (`orders → sub_orders →
  order_items → order_item_discounts` and `order_item_alternatives`), and `products → product_terms`.
- Every other FK (`vendor_id`, `product_id`, `vendor_product_id`, `customer_id`,
  `category_id`, `discount_rule_id`) is `->noActionOnDelete()`. Order history must survive catalog changes anyway.
- **Never `restrictOnDelete()`**: Laravel emits `ON DELETE RESTRICT`, which SQL Server rejects as a
  syntax error. `NO ACTION` is SQL Server's restrict: the delete fails while a child row exists.

## Unique indexes and NULL

A SQL Server unique index allows only **one** NULL. So:

- Make unique columns `NOT NULL` (`orders.idempotency_key` is required).
- If a nullable unique column is ever needed, use a filtered index via raw SQL:
  `CREATE UNIQUE INDEX ... WHERE col IS NOT NULL`.

## Indexes that carry the query budget

```php
// vendor_products: a product's offers, cheapest first: one covered seek, no sort
$table->unique(['vendor_id', 'product_id']);
DB::statement('CREATE INDEX ix_vp_lookup ON vendor_products (product_id, is_active, price_agorot, vendor_id)');
```

Every FK column gets an index. SQL Server doesn't create one automatically.

Avoid **filtered indexes on parameterized predicates**: Laravel binds `is_active = ?` as a
parameter, and SQL Server won't match a filtered index (`WHERE is_active = 1`) against a
parameter. Put the flag in the index key instead, as `ix_vp_lookup` does.

## Statement limits

- **2100 parameters per statement.** A bulk insert of N rows × C columns must stay below it.
  The cart is capped at 100 lines in the FormRequest, which keeps the sub-order and item inserts
  to one statement each. Discounts and alternatives can have several rows per line, so they are inserted
  250 rows at a time. If the cap is ever raised, chunk the others too.

## Migrations

- One migration per table, in FK order. Raw SQL only for things the schema builder can't express
  (INCLUDE indexes, filtered indexes), with a matching `down()`.
- Seeders use plain bulk `insert()` with fixed ids, so tests and demos are deterministic. Explicit
  identity values need `SET IDENTITY_INSERT [t] ON` on the same connection (`DemoSeeder::insertWithIds`).
