# ![CrazyPHP](docs/Media/crazyphp.svg)

<p align="center">
  <strong>My crazy framework for creating ultra-fast webapps.</strong>
</p>

<p align="center">
  <a href="#quick-start">Quick start</a> ·
  <a href="#your-first-page">Your first page</a> ·
  <a href="#cli-reference">CLI</a> ·
  <a href="#documentation">Documentation</a> ·
  <a href="CHANGELOG.md">Release notes</a>
</p>

<p align="center">
  <a href="https://www.bestpractices.dev/projects/18339"><img src="https://www.bestpractices.dev/projects/18339/badge" alt="OpenSSF Best Practices"></a>
  <a href="https://www.bestpractices.dev/projects/18339/baseline-1"><img src="https://www.bestpractices.dev/projects/18339/baseline" alt="OpenSSF Baseline Level 1"></a>
  <a href="https://scorecard.dev/viewer/?uri=github.com/kekefreedog/CrazyPHP"><img src="https://api.scorecard.dev/projects/github.com/kekefreedog/CrazyPHP/badge" alt="OpenSSF Scorecard"></a>
  <br>
  <a href="https://github.com/kekefreedog/CrazyPHP/actions/workflows/testing.yml"><img src="https://github.com/kekefreedog/CrazyPHP/actions/workflows/testing.yml/badge.svg?branch=main" alt="Tests on main"></a>
  <a href="https://app.codecov.io/gh/kekefreedog/CrazyPHP/tree/main"><img src="https://codecov.io/gh/kekefreedog/CrazyPHP/branch/main/graph/badge.svg" alt="PHP and TypeScript coverage on main"></a>
  <a href="https://github.com/kekefreedog/CrazyPHP/actions/workflows/security.yml"><img src="https://github.com/kekefreedog/CrazyPHP/actions/workflows/security.yml/badge.svg?branch=main" alt="Security checks on main"></a>
  <a href="phpstan.neon"><img src="https://img.shields.io/badge/dynamic/yaml?url=https%3A%2F%2Fraw.githubusercontent.com%2Fkekefreedog%2FCrazyPHP%2Fmain%2Fphpstan.neon&amp;query=%24.parameters.level&amp;label=PHPStan&amp;prefix=level%20&amp;color=4F5B93" alt="PHPStan analysis level on main"></a>
</p>

## Quick start

Start in an empty directory with **PHP 8.3–8.5** and **Composer**. For a web app or website, install **Node.js and npm** too. The [project setup guide](docs/NewProject.md) also covers running the tools in Docker.

```sh
mkdir my-app
cd my-app
composer require kzarshenas/crazyphp
php vendor/kzarshenas/crazyphp/bin/CrazyCommand new project
```

Choose the PHP version installed on your machine. For a first run, select **Application**, leave the database selection empty and accept **Vite**. The wizard installs dependencies and builds the frontend.

**Building an API?** Choose **REST API** to skip the frontend entirely. Use [API v1](docs/Api/SchemaApiResponse.md) for custom controllers and [API v2](docs/Api/Api2/About.md) for operations on [YAML models](docs/Model/About%20Model.md).

### Run locally with Docker

From the application directory, generate the stack and start it with Docker Compose.

```sh
php vendor/kzarshenas/crazyphp/bin/CrazyDocker new
docker compose up -d
```

For example, choose **Nginx**, **HTTP** and port **8080**, then open [localhost:8080](http://localhost:8080). If you picked another port, use the address in the generated `docker/README.md`. Stop the stack with `docker compose down`.

See the [Docker guide](docs/Docker/InstallDocker.md) for Apache, FrankenPHP, HTTPS and database services. For a native web server, set the document root to `public/` and route application requests to `public/index.php`.

## Your first page

In a generated **Application**, change the Home page heading in two files.

**1. Set the page data in PHP.** In `app/Controller/App/Home.php`, replace the existing `$state` assignment inside `get()`. Keep the HTML rendering and response code below it.

```php
$state = static::State()
    ->pushColorSchema()
    ->pushResultsWithKey("visitor", "Ada")
    ->render()
;
```

**2. Use the same key in Handlebars.** Replace the heading in `app/Environment/Page/Home/template.hbs`.

```handlebars
<h1>Hello, {{visitor}}!</h1>
```

**3. Rebuild and reload.** Run this from the application root, then refresh the page to see **Hello, Ada!**

```sh
php vendor/kzarshenas/crazyphp/bin/CrazyFront run build
```

On a direct visit to Home, PHP renders the template. During in-app navigation, the browser requests [page state](docs/Src/State.md) from the same controller and renders the template with the new data. Add browser behavior in `app/Environment/Page/Home/index.ts` and styles in `style.scss`.

## CLI reference

Run these commands from the **application root**. Add `--docker` to a CrazyPHP command to run its tools in the CLI container.

```sh
# Generate a route and its controller
php vendor/kzarshenas/crazyphp/bin/CrazyCommand new router

# Create a reusable partial
php vendor/kzarshenas/crazyphp/bin/CrazyCommand new partial

# Rebuild frontend assets as you edit
php vendor/kzarshenas/crazyphp/bin/CrazyFront run watch
```

The watcher compiles assets for your PHP server. Keep that server running while you work.

<details>
<summary><strong>Router types, extensions and cleanup</strong></summary>

Use these actions after `php vendor/kzarshenas/crazyphp/bin/CrazyCommand`.

| Task                      | Actions                                                   |
| ------------------------- | --------------------------------------------------------- |
| Routes                    | `new router` · `delete router`                            |
| Router types              | `new routerType` · `delete routerType`                    |
| Partials                  | `new partial` · `delete partial`                          |
| Extensions                | `new extension` · `update extension` · `delete extension` |
| Empty the framework trash | `delete trash`                                            |

To remove generated Docker configuration, use `php vendor/kzarshenas/crazyphp/bin/CrazyDocker delete`.

**Back up your work before using `CrazyCommand delete project`.** It removes application files, configuration, local database files and custom files. Only the restored `composer.json`, `vendor/` and `.git/` remain. Read the [project deletion guide](docs/NewProject.md#5-remove-a-project) first.

</details>

<details>
<summary><strong>Application environment and path tokens</strong></summary>

[Env](src/Model/Env.php) stores application values in `$GLOBALS["__CRAZY_APP"]`. CrazyPHP resolves path tokens such as `@app_root` in framework paths.

| Key                       | Token                      | Purpose                       |
| ------------------------- | -------------------------- | ----------------------------- |
| `CRAZYPHP_ROOT`           | `@crazyphp_root`           | Installed framework directory |
| `APP_ROOT`                | `@app_root`                | Application root              |
| `APP_ASSETS`              | `@app_assets`              | Application assets            |
| `PHPUNIT_TEST`            | `@phpunit_test`            | Test mode flag                |
| `CONFIG_LOCATION`         | `@config_location`         | Configuration directory       |
| `ROUTER_APP_PATH`         | `@router_app_path`         | Frontend page directory       |
| `ROUTER_CONTROLLER_PATH`  | `@router_controller_path`  | PHP controller directory      |
| `ROUTER_TYPE_PATH`        | `@router_type_path`        | Router type directory         |
| `TRASH_PATH`              | `@trash_path`              | Framework trash directory     |
| `TRASH_DISABLE`           | `@trash_disable`           | Disable trash backups         |
| `PARAMETERS_URL_OVERRIDE` | `@parameters_url_override` | Override route arguments      |

</details>

## Documentation

| Topic               | Guides                                                                                                                                                                           |
| ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Project setup       | [New project](docs/NewProject.md) · [Folder structure](docs/Structure/CreateFolderStructure.md) · [Migrations](docs/Core/Migration.md)                                           |
| Routing             | [Router adapters](docs/Src/Router.md) · [Configuration](docs/Src/ConfigRouter.md) · [CLI](docs/Cli/CrazyRouter.md)                                                               |
| Pages               | [Pages](docs/Src/Pages.md) · [State](docs/Src/State.md) · [Partials](docs/Src/Partials.md) · [Components](docs/Src/Components.md)                                                |
| Forms               | [Form controls](docs/Src/Forms.md) · [Validation](docs/Model/Validate.md) · [Remembering values](docs/Src/FormPersistence.md)                                                    |
| APIs                | [API v2](docs/Api/Api2/About.md) · [Requests](docs/Api/SchemaApiRequest.md) · [Responses](docs/Api/SchemaApiResponse.md) · [Query parameters](docs/Api/SpecialsGetParameters.md) |
| Data                | [Models](docs/Model/About%20Model.md) · [Model methods](docs/Api/Model.md) · [PostgreSQL](docs/Model/Postgresql.md) · [Cache](docs/Src/Cache.md)                                 |
| Application context | [Context data](docs/Core/Context.md) · [Schema](docs/Src/Context.md) · [Clock](docs/Src/Clock.md)                                                                                |
| Assets              | [Asset registration](docs/Cli/CrazyAsset.md) · [Favicons](docs/Src/Favicon.md)                                                                                                   |
| Docker              | [Setup](docs/Docker/InstallDocker.md) · [PHP](docs/Docker/Php.md) · [Node.js](docs/Docker/Node.md) · [Nginx](docs/Docker/Nginx.md)                                               |
| Database containers | [MariaDB](docs/Docker/Mariadb.md) · [MySQL](docs/Docker/Mysql.md) · [MongoDB](docs/Docker/Mongo.md) · [PostgreSQL](docs/Docker/Postgresql.md)                                    |

## Contributing and security

[System design, interfaces and security assessment](docs/Security.md) · [Maintainers](CONTRIBUTING.md#maintainers-and-contributors)

[Verify signed release assets and dependency reports](CONTRIBUTING.md#verify-a-release)

[Report a bug or suggest a feature](https://github.com/kekefreedog/CrazyPHP/issues) · [What to test](CONTRIBUTING.md#what-to-test) · [Open a pull request](CONTRIBUTING.md#prepare-a-pull-request) · [Review and approval](CONTRIBUTING.md#review-and-approval) · [Report a vulnerability privately](SECURITY.md)

To work on CrazyPHP itself, run these commands from the **framework checkout**.

```sh
composer install
npm install
composer test
composer test:owasp
TZ=UTC npm test
```

The [OWASP HTTP checks](CONTRIBUTING.md#owasp-http-checks) verify public error responses, headers and cookie attributes. See the [contribution guide](CONTRIBUTING.md) for coverage reports and Docker integration tests.

### Performance benchmarks

| Command                      | Measures                                                                        |
| ---------------------------- | ------------------------------------------------------------------------------- |
| `composer bench`             | PHP routing and Handlebars compilation and rendering                            |
| `npm run bench`              | HTTP latency, decoding and JSON vs. MessagePack transport with and without gzip |
| `npm run bench -- --browser` | Browser timings at the local URL printed by the command                         |

The [benchmark guide](tests/Bench/README.md) explains how to reproduce results and compare equivalent workloads in CrazyPHP, Laravel and Symfony.

## License

CrazyPHP's PHP and TypeScript source is available under the [Mozilla Public License 2.0](LICENSE).
For commercial licensing or professional support, contact [kevin.zarshenas@gmail.com](mailto:kevin.zarshenas@gmail.com).
