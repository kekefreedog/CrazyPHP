# CrazyPHP system design and security assessment

This review covers the [v1.4.0 source release](https://github.com/kekefreedog/CrazyPHP/releases/tag/v1.4.0),
the generated application and the release process. The framework supplies
building blocks. Each application chooses routes, identities, access policies,
storage and deployment settings. Review those decisions again when deploying
an application or upgrading existing generated files.

## Actors and data flow

1. **The application developer** runs the [project generator](NewProjectInternals.md)
   in an empty directory. It validates choices, writes application files and
   configuration, calls Composer and, for web frontends, runs npm and the
   selected bundler. Dependencies, plugins and extensions run with the
   developer's filesystem permissions. Docker can mount the same checkout.
2. **The operator** supplies secrets, file permissions, service endpoints
   and TLS configuration. The web server serves static files from `public/`
   and forwards application requests to PHP. Keep configuration, dependencies,
   logs, source and backups outside the document root.
3. **A visitor or API client** sends a request. The [router](Src/Router.md)
   matches a method and path, constructs the [request context](Core/Context.md)
   and dispatches middleware and a controller. The application must decide
   whether this identity may perform this action on this record before
   fetching or changing data.
4. **The PHP controller** reads request data, calls models, files or external
   services and selects response data. The server renders a Handlebars page,
   returns an asset or serializes an API response. Anything sent in page
   state is visible to the client, including values absent from the HTML.
5. **The browser** loads the generated assets, attaches components and can
   render subsequent pages from templates and state. User input, persisted
   values and client-side state cross back into PHP as untrusted input.
6. **Optional workers and extensions** run application tasks or exchange
   messages with other services. Their service accounts and files can have
   different privileges from a signed-in web user.
7. **Contributors and the maintainer** submit and review changes through
   GitHub. When starting an issue with [CrazyDev](../bin/CrazyDev), check the
   edited title and description for private data before confirming publication.
   The title also supplies the draft PR title and part of the branch name.
   Actions tests pull requests and builds unsigned previews.
   Publication triggers a separate signing job. Consumers can verify the
   attached archive before installing it and report issues
   [privately](../SECURITY.md).

## External interfaces

### HTTP and browser

| Caller and entry point | Input | Result |
| --- | --- | --- |
| Browser, [application and asset routes](../resources/Yml/Router.yml) | HTTP method, configured path and parameters, cookies, form values and uploads | HTML or page state, static assets, redirects or an error response. Generated routes include the site root, favicon and manifest. |
| API client, [v1 routes](Api/SchemaApiRequest.md) | Controller-specific path, query options, filters, sorting, fields, pagination and request body | [Response envelope](Api/SchemaApiResponse.md) with data or errors and HTTP status. The starter configuration includes a configuration controller. Restrict its output to public values. |
| API client, [v2 model routes](../resources/Yml/Api.yml) | Entity, ID, count, date, filters, field values or a batch of operations | Entity metadata, records, counts, mutation results or errors. [Model configuration](Model/About%20Model.md) determines the available fields and driver. |
| Frontend developer, [TypeScript entry point](../src/Front/index.ts) | Import from `crazyphp` in the application build. Pass typed options, templates, DOM elements, events, request data and state to the exported modules. | [Pages](Src/Pages.md), [components](Src/Components.md), [forms](Src/Forms.md), [state notifications](Src/State.md), navigation, decoded responses and utility results. [Form persistence](Src/FormPersistence.md) can retain selected values locally. |

For double-encoded [shared form links](Src/Forms.md#shared-get-filters),
`Query::canonicalFilterQuery()` decodes one additional layer for specified
form groups. Choose the groups in the controller and validate the resulting
fields and values as on any ordinary GET request. The helper emits no
response. For a redirect on the current route, prefix its non-null result
with a literal `?` to keep the target local.

For binary downloads, `Crazyrequest` accepts `responseType: "blob"` and
returns the original response bytes even for HTTP errors. Check
`lastResponse?.ok` before using the Blob. This mode bypasses the decoded
request cache. Set `requestOptions.cache` to `"no-store"` for private files
and release temporary object URLs when the view closes.

With the default API prefixes, `GET /api/v2/list` lists entities. Under
`/api/v2/{entity}/`, use GET with `all`, `fields`, `filter`, `count`,
`{id}`, `last/{count}` or `new/from/{date}`. Use POST with `create`, PUT
with `update/{id}` and DELETE with `delete/{id}`. The batch endpoint accepts
POST, PUT or DELETE at `/api/v2/batch`. See the [request examples](Api/SchemaApiRequest.md)
and [route definitions](../resources/Yml/Api.yml) for method and body details.
Check the returned content type before decoding JSON or MessagePack. The
configured build mode can take precedence over the client's `Accept` header.

### Client address rules

The [firewall middleware](../src/Library/Internet/Firewall.php) checks the
web server's `REMOTE_ADDR`. Before upgrading a reverse-proxied application,
configure the web server to resolve the client address only from trusted
proxies and verify what PHP receives. Otherwise the rules apply to the
proxy itself. A missing or invalid address produces HTTP 403. The
`getClientIp()` helper can still read header-only metadata for display.

In [Firewall.yml](../resources/Yml/Firewall.yml), `host.excluded` takes
precedence over `host.allowed`. Each list accepts individual IPv4 and IPv6
addresses, IPv4 CIDR networks and `"*"`. An empty allowed list permits all
valid addresses except exclusions. A nonempty allowed list requires a match.
Invalid entries and IPv6 networks are ignored. Check both an allowed and a
denied request through the deployed web server after changing these rules.

### PHP and services

| Entry point | Input and output |
| --- | --- |
| [PHP library](../composer.json) and [extension interfaces](../src/Interface) | Load `vendor/autoload.php` and use the `CrazyPHP\` namespace. Register routes, controllers, model drivers and callbacks through application configuration. Controllers receive request context and produce responses. Drivers translate model operations into backend requests and return records or status. |
| [Configuration](Src/ConfigRouter.md) and [environment](../src/Model/Env.php) | Operators provide YAML settings, paths and environment values. PHP resolves paths, selects adapters and loads application configuration. [Templates](Src/Partials.md) combine context and helpers into HTML. |
| [Models](Api/Model.md), [databases](Model/Postgresql.md) and [cache](Src/Cache.md) | Model methods accept fields, identifiers, filters and options and read or change records via the selected driver. Cache clients exchange keys, values and expiration times with files, MongoDB or optional Redis. |
| [Uploads](../src/Library/Http/RequestBody.php) and files | Multipart requests produce form fields and temporary upload metadata. Applications choose storage, authorization and download behavior. The CLI and application also write generated files, caches and logs. |
| [WebSocket](../src/Core/Websocket.php) and [workers](../resources/Extensions/CrazyWorkers/readme.md) | The Workerman example accepts connections, logs input and echoes a message to the sender. Timer workers load a class and timing arguments from the application and execute callbacks with application-defined effects. |
| [Optional extensions](../resources/Extensions) | Authentication adapters use configured credentials and identity records. File transfer adapters use connection settings and remote paths. ShotGrid uses service credentials and model queries to exchange records. Enable only the integrations required by the application. |

### Command line and distribution

Run `php vendor/kzarshenas/crazyphp/bin/<command>` from the application
root. [CLI options](NewProjectInternals.md) select the runtime and control
confirmation prompts. Treat the working directory as part of the input.

| Command | Input and effect |
| --- | --- |
| [CrazyCommand](../README.md#cli-reference) | Project, route, partial and extension choices generate, modify or remove application files. Project deletion also removes local data. |
| [CrazyDocker](Docker/InstallDocker.md) | Server, PHP and network selections produce Docker configuration. Operators start and stop containers with Docker Compose. |
| [CrazyFront](NewProject.md) and [CrazyAsset](Cli/CrazyAsset.md) | Build, development or watch scripts compile browser assets and update build metadata. Asset registration updates the application asset configuration. |
| [CrazyMigration](Core/Migration.md) | `check` reports pending file changes. `run` applies migration rules to the application. |
| [CrazyWebsocket and CrazyWorkers](../src/Cli/Core.php) | Process commands control the optional listener and background worker lifecycle using application configuration. |
| [Release workflow](../.github/workflows/release-artifacts.yml) | A GitHub release event supplies the tag and commit. Git, Composer and npm produce a source archive, checksums and two runtime dependency reports. The publication job verifies three attestation bundles and publishes them with the assets and an [in-toto export of the signed provenance](../CONTRIBUTING.md#verify-the-in-toto-export). |

## Security assessment

Reviewed on 18 December 2026 using the design, release workflow, configuration
and regression tests. This is a maintainer-facing risk review. It does not
establish that a particular deployment is secure. Priorities reflect exposure
and potential harm in a web application handling private records.

| Priority and scenario | Why it matters | Safeguards and verification |
| --- | --- | --- |
| High — unauthorized record access | An exposed API may serve users with different permissions. One missing decision can expose or alter another user's data. | Apply identity and record-level checks to reads, writes, metadata and every batch item. Test allowed and denied operations with two accounts. Check that denied writes leave storage unchanged. |
| High — unsafe rendering or disclosure | User input frequently flows into HTML, page state, errors and browser storage. A mistake can expose data or run unintended script in the page. | Send only public fields, escape for the output context and keep secrets out of persisted forms. Check [state updates](../tests/Front/Library/stateStore.test.ts) and [HTTP error responses](../tests/Security/OwaspHttpTest.php). Review custom templates separately. |
| High — deployment and session mistakes | Generated files can outlive framework updates. Public configuration, development credentials or incorrect TLS assumptions can expose sessions and databases. | Set unique credentials, restrict the document root, review [PHP session settings](Docker/InstallDocker.md#php-sessions) and test cookies through the actual proxy. Protect cookie-authenticated changes against cross-site requests. |
| High — unsafe file or data operations | Uploaded files, configurable queries and destructive CLI operations can affect persistent data. | Validate fields and upload limits, separate uploads from executable files and restrict database privileges. Keep backups. Verify [SQL filter behavior](../tests/Library/Database/SqlFilterTest.php) and rehearse migrations in a disposable copy. |
| High impact, less frequent — compromised build inputs | Dependency updates, extensions and publication affect every downstream installation. A successful build alone cannot establish provenance. | Review [dependency changes](../CONTRIBUTING.md#select-and-track-dependencies), audit application lockfiles and [verify release signatures](../CONTRIBUTING.md#verify-a-release). Registry packages and GitHub's automatic archives are outside those signatures. |
| Deployment dependent — service exposure and resource exhaustion | Large requests, background jobs, shared caches and persistent connections can consume resources or mix data between users. | Bound request sizes, job duration and connections. Separate cache keys and service credentials by application. Keep example listeners private and avoid sensitive message logging. Test quotas and cleanup under realistic load. |

Before a release, rerun the [framework checks](../CONTRIBUTING.md#set-up-the-framework)
and reassess changes to routes, persistence, generated files, dependencies or
privileged automation. Application owners should repeat the deployment checks
above when their integrations or data sensitivity change.
