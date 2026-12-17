# PostgreSQL models

Enable `pdo_pgsql` in the PHP runtime serving the application. CrazyPHP loads
`Postgresql` through the usual `Core\Model` facade and API v2 model routes.

## Database

Replace the disabled `postgresql` entry in `config/Database.yml` with the
connection for your application. Keep other database entries intact. Substitute
the application credentials locally and keep secrets out of version control.

```yaml
Database:
  collection:
    postgresql:
      engine: 'CrazyPHP\Library\Database\Driver\Postgresql'
      host: localhost
      port: 5432
      database:
        - crazy_db
      users:
        - login: crazyuser
          password: "replace-with-your-password"
```

By default the driver selects the first database and first user. A model can
override `database` by name and `user` by index or login under `driver.arguments`.
The singleton reuses PDO sessions for matching endpoints, databases and
credentials. The generated Docker stack supplies its own runtime host and port.

For manual provisioning, `CrazyPHP\Library\Database\Driver\Postgresql::setup()`
connects to the `postgres` maintenance database with the configured `root`
account or the first user. That account must already exist and have permission
to create the missing databases and roles. Setup preserves existing passwords
and grants configured users database connection and schema creation rights.
Model requests do not run this provisioning step.

## Model

Add a model to `config/Model.yml`. Use the exact class spelling `Postgresql`.
The default table name is the entity name. PostgreSQL identifiers are quoted,
so `Project` and `project` refer to different tables.

```yaml
Model:
  - name: Project
    driver:
      name: Postgresql
      arguments:
        table: projects
        createTable: true
    attributes:
      - name: id
        type: INT
      - name: name
        type: VARCHAR
        required: true
        process:
          - trim
      - name: active
        type: BOOL
        default: true
      - name: details
        type: JSONB
```

The driver creates a missing table by default. Set `createTable: false` for
externally managed schemas. Existing tables are never migrated automatically.
An omitted `id` gets an integer identity primary key. The types `JSON`, `JSONB`
and `ARRAY` use JSONB storage. Create referenced tables first. Declaring
`reference: Team` creates a foreign key to that model's `id` with cascading
updates and deletes.

## Usage

```php
use CrazyPHP\Core\Model;

# Open the configured model
$projects = new Model("Project");

# Insert a record and read its generated ID
$id = $projects->create([
    "name"       =>  "Alpha",
    "details"    =>  [
        "department"    =>  "Lighting"
    ]
])[0];

# Read the first page of active projects
$page = $projects->readWithFilters(
    [
        "active"    =>  true
    ],
    "-id",
    null,
    [
        "limit"               =>  20,
        "page"                =>  1,
        "pageStateProcess"    =>  true
    ]
);

# Update only the selected field
$projects->updateById($id, [
    "active"    =>  false
]);
```

Reads return rows. With `pageStateProcess`, the result contains `records`
and `_metadata` including the filtered total before pagination. Grouped reads
return the group keys and a `count` per group. Use `fields` for projection,
`loadReference` to expand foreign keys and `extended` for nested entities.

SQL model filters use `*Al` for names starting with Al, `ha*` for names ending
in ha and `*ph*` for names containing ph. PostgreSQL uses case-sensitive `LIKE`.
An array of literal values selects matching rows with `IN`. Empty lists match
no rows. Updates and deletes return the affected count in a one-element array
and require an ID or nonempty filters.

Use the `*WithSql` methods only with trusted application SQL. Pass values
separately through `options["parameters"]` or the write method's data argument.
Use `RETURNING` to request rows from raw writes.

## Tests

Run `php vendor/bin/phpunit tests/Library/Database/PostgresqlTest.php` without
a database. For integration tests, select a disposable server with a login
that can create schemas. The tests roll back each isolated schema.

```sh
CRAZY_PG_TEST_HOST=127.0.0.1 CRAZY_PG_TEST_USER=crazytest \
  php vendor/bin/phpunit tests/Library/Database/PostgresqlIntegrationTest.php
```

Set `CRAZY_PG_TEST_PASSWORD` in the test environment. Optional overrides
`CRAZY_PG_TEST_PORT` and `CRAZY_PG_TEST_DATABASE` default to `5432` and `postgres`.
