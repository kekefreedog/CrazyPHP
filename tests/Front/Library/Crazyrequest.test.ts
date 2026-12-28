/**
 * Crazyrequest Test
 *
 * Regression tests for cached requests, request modes and query string
 * serialization.
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */

/**
 * Dependances
 */
import Crazyrequest from "../../../src/Front/Library/Crazyrequest";
import {afterEach, describe, it, mock} from "node:test";
import assert from "node:assert/strict";
import localforage from "localforage";

/** @var baseUrl Absolute URL accepted by the Node Request constructor */
const baseUrl = "https://app.test/api/items";

/**
 * Install Memory Cache
 *
 * Replace the browser storage driver with an isolated in-memory store.
 *
 * @param records Initial cached records
 * @returns {{storage:Map<string, unknown>, reads:string[]}} Store and read keys
 */
const installMemoryCache = (records:Record<string, unknown> = {}):{storage:Map<string, unknown>, reads:string[]} => {

    // Prepare the isolated storage
    const storage = new Map<string, unknown>(Object.entries(records));

    // Prepare the list of requested keys
    const reads:string[] = [];

    // Restrict every cache instance to this store
    mock.method(localforage, "createInstance", () => ({
        ready: async() => undefined,
        getItem: async(key:string) => {

            // Record the requested key
            reads.push(key);

            // Return result
            return storage.has(key) ? storage.get(key) : null;

        },
        setItem: async(key:string, value:unknown) => {

            // Persist the value
            storage.set(key, value);

            // Return result
            return value;

        },
    }));

    // Return result
    return {storage, reads};

};

// Restore replaced globals after each test
afterEach(() => {

    // Restore fetch and storage mocks
    mock.restoreAll();

});

// Verify cached request reads and keys
describe("Crazyrequest cache", () => {

    // Serve a stored response without network access
    it("resolves a cached request from the request cache without fetching", async() => {

        // Prepare an empty store to learn the request key
        const probe = installMemoryCache();

        // Fail on any network access
        const send = mock.method(globalThis, "fetch", async() => {

            // Reject unexpected network access
            throw new Error("Network must not be used for cached requests");

        });

        // Read once to discover the deterministic request key
        await new Crazyrequest(baseUrl, {cache: true}).fetch({page: 2});

        // Read the computed key
        const key = probe.reads.find(item => !["dateCreated", "dateUpdated", "dateLoaded"].includes(item))!;

        // Populate the store with a cached response
        probe.storage.set(key, {results: ["cached"]});

        // Repeat the same request
        const result = await new Crazyrequest(baseUrl, {cache: true}).fetch({page: 2});

        // Return the cached payload
        assert.deepEqual(result, {results: ["cached"]});

        // Avoid network access
        assert.equal(send.mock.callCount(), 0);

        // Hash keys as a stable hexadecimal digest
        assert.match(key, /^[0-9a-f]{40}$/);

    });

    // Separate cache entries by request body
    it("derives distinct cache keys for different request bodies", async() => {

        // Prepare an isolated store
        const probe = installMemoryCache();

        // Avoid network access
        mock.method(globalThis, "fetch", async() => Response.json({}));

        // Read the first body
        await new Crazyrequest(baseUrl, {cache: true}).fetch({page: 1});

        // Read the second body
        await new Crazyrequest(baseUrl, {cache: true}).fetch({page: 2});

        // Read the first body again
        await new Crazyrequest(baseUrl, {cache: true}).fetch({page: 1});

        // Ignore cache metadata reads
        const keys = probe.reads.filter(item => !["dateCreated", "dateUpdated", "dateLoaded"].includes(item));

        // Separate different bodies
        assert.notEqual(keys[0], keys[1]);

        // Reuse the key for the same body
        assert.equal(keys[0], keys[2]);

    });

    // Allow browser caching for cached requests
    it("does not send cache-busting headers when caching is enabled", () => {

        // Prepare an isolated store
        installMemoryCache();

        // Prepare the cached request
        const request = new Crazyrequest(baseUrl, {cache: true});

        // Read the outgoing headers
        const headers = request.requestOptions!.headers as Headers;

        // Omit the pragma header
        assert.equal(headers.get("Pragma"), null);

        // Omit the cache control header
        assert.equal(headers.get("Cache-Control"), null);

    });

});

// Verify request modes, headers and bodies
describe("Crazyrequest request options", () => {

    // Send external requests in opaque mode
    it("uses no-cors without credentials for external requests", async() => {

        // Capture the outgoing request
        const send = mock.method(globalThis, "fetch", async() => new Response(null));

        // Prepare the external request
        const request = new Crazyrequest("https://cdn.test/data.json", {from: "external"});

        // Check the selected mode
        assert.equal(request.requestOptions!.mode, "no-cors");

        // Leave credentials to the browser default
        assert.equal(request.requestOptions!.credentials, undefined);

        // Send the request
        assert.equal(await request.fetch(), null);

        // Forward the opaque mode to fetch
        assert.equal((send.mock.calls[0].arguments[0] as Request).mode, "no-cors");

    });

    // Keep internal requests on the application origin
    it("uses same-origin credentials for internal requests and keeps an explicit Accept header", () => {

        // Prepare the request with a custom media type
        const request = new Crazyrequest(baseUrl, {header: {Accept: "text/csv"}});

        // Restrict the mode to the application origin
        assert.equal(request.requestOptions!.mode, "same-origin");

        // Send same-origin cookies
        assert.equal(request.requestOptions!.credentials, "same-origin");

        // Preserve the caller's media type
        assert.equal((request.requestOptions!.headers as Headers).get("Accept"), "text/csv");

    });

    // Negotiate the media type from the response type
    it("leaves Accept unset for non-negotiated response types and requests msgpack first when selected", () => {

        // Prepare a text request
        const text = new Crazyrequest(baseUrl, {responseType: "text"});

        // Do not advertise a structured format
        assert.equal((text.requestOptions!.headers as Headers).get("Accept"), null);

        // Prepare a binary request
        const binary = new Crazyrequest(baseUrl, {responseType: "msgpack"});

        // Prefer msgpack while accepting JSON
        assert.equal((binary.requestOptions!.headers as Headers).get("Accept"), "application/msgpack, application/json;q=0.9");

    });

    // Accumulate GET filters across calls
    it("appends repeated GET bodies to the existing query parameters", async() => {

        // Capture outgoing requests
        const send = mock.method(globalThis, "fetch", async() => Response.json({ok: true}));

        // Prepare a reusable request
        const request = new Crazyrequest(baseUrl);

        // Send the first filter
        assert.deepEqual(await request.fetch({page: 1}), {ok: true});

        // Send the second filter
        await request.fetch({sort: "name"});

        // Read the second URL
        const url = new URL((send.mock.calls[1].arguments[0] as Request).url);

        // Keep both filters
        assert.equal(url.search, "?page=1&sort=name");

        // Ignore non-object GET bodies
        await request.fetch("ignored");

        // Keep the existing query
        assert.equal(new URL((send.mock.calls[2].arguments[0] as Request).url).search, "?page=1&sort=name");

    });

    // Keep the legacy JSON reader working
    it("parses JSON from a response through the legacy getJson helper", async() => {

        // Prepare the request
        const request = new Crazyrequest(baseUrl);

        // Prepare a response holder
        const response = Response.json({id: 7}) as Response & {value?:Promise<unknown>};

        // Read JSON through the helper
        (request as unknown as {getJson:(result:Response) => void}).getJson(response);

        // Expose the parsed promise on the response
        assert.deepEqual(await response.value, {id: 7});

    });

    // Fail fast without request options
    it("rejects a body when request options were removed", async() => {

        // Prepare the request
        const request = new Crazyrequest(baseUrl);

        // Simulate a broken request instance
        request.requestOptions = undefined;

        // Reject before network access
        assert.throws(() => request.fetch({}), /Request options have te be already set/);

    });

});

// Verify nested query string serialization
describe("Crazyrequest query strings", () => {

    // Flatten mixed list items
    it("serializes arrays with null, scalar and nested object items", () => {

        // Prepare a mixed list
        const query = Crazyrequest.toQueryString({
            tags: ["a b", null, {id: 3, label: "x"}, {}, 0],
            empty: [],
        });

        // Decode the query for readability
        assert.deepEqual(Array.from(new URLSearchParams(query)), [
            ["tags[0]", "a b"],
            ["tags[1]", ""],
            ["tags[2][id]", "3"],
            ["tags[2][label]", "x"],
            ["tags[4]", "0"],
        ]);

    });

    // Keep array indexes under the parent key
    it("serializes nested arrays inside prefixed objects", () => {

        // Prepare nested filters
        const query = Crazyrequest.toQueryString({filters: {status: ["open", "closed"], owner: null}});

        // Keep the prefixed nesting
        assert.deepEqual(Array.from(new URLSearchParams(query)), [
            ["filters[status][0]", "open"],
            ["filters[status][1]", "closed"],
            ["filters[owner]", ""],
        ]);

    });

    // Rewrite bracket keys only under a prefix
    it("moves bracketed keys under a prefix and leaves them unchanged without one", () => {

        // Prepare a prefixed bracket key
        assert.equal(decodeURIComponent(Crazyrequest.toQueryString({"ids[]": 4}, "where")), "where[ids][]=4");

        // Keep the key without a prefix
        assert.equal(decodeURIComponent(Crazyrequest.toQueryString({"ids[]": 4})), "ids[]=4");

        // Skip empty nested objects
        assert.equal(Crazyrequest.toQueryString({meta: {}}), "");

    });

    // Serialize own entries only
    it("ignores inherited enumerable entries", () => {

        // Prepare an inherited value
        const values = Object.create({inherited: "no"});

        // Set the own value
        values.own = "yes";

        // Keep only own entries
        assert.equal(Crazyrequest.toQueryString(values), "own=yes");

        // Keep only own entries in the legacy serializer
        assert.equal(Crazyrequest.toQueryStringLegacy(values), "own=yes");

    });

    // Match the legacy serializer's bracket handling
    it("keeps legacy bracket keys with and without a prefix", () => {

        // Prepare a bracket key without prefix
        assert.equal(decodeURIComponent(Crazyrequest.toQueryStringLegacy({"tags[]": "a"})), "tags[]=a");

        // Prepare a bracket key with prefix
        assert.equal(decodeURIComponent(Crazyrequest.toQueryStringLegacy({"tags[]": "a"}, "task")), "task[tags][]=a");

        // Prepare nested objects
        assert.equal(decodeURIComponent(Crazyrequest.toQueryStringLegacy({a: {b: 1}})), "a[b]=1");

    });

});

// Exercise opt-in binary responses through the public request API
describe("Crazyrequest binary responses", () => {

    // Preserve bytes that cannot be decoded as UTF-8
    it("returns the original image, MIME type and response metadata", async() => {

        // Include invalid UTF-8 and a null byte
        const bytes = new Uint8Array([137, 80, 78, 71, 0, 255]);

        // Return a binary fixture without network access
        mock.method(globalThis, "fetch", async() => new Response(bytes, {
            headers: {
                "Content-Type": "image/png",
                "X-Request-ID": "fixture"
            }
        }));

        // Opt into the binary decoder
        const request = new Crazyrequest(baseUrl, {responseType: "blob"});

        // Decode the attachment
        const image = await request.fetch();

        // Require an actual browser Blob
        assert.ok(image instanceof Blob);

        // Preserve the entire original payload
        assert.deepEqual(new Uint8Array(await image.arrayBuffer()), bytes);

        // Keep the content type on the file
        assert.equal(image.type, "image/png");

        // Expose the decoded content type
        assert.equal(request.lastResponseContentType, "image/png");

        // Preserve headers for the caller
        assert.equal(request.lastResponse?.headers.get("X-Request-ID"), "fixture");

    });

    // Accept a body without a content type
    it("keeps an empty error response inspectable", async() => {

        // Simulate an empty HTTP error
        mock.method(globalThis, "fetch", async() => new Response(null, {status: 404}));

        // Request bytes even for a missing attachment
        const request = new Crazyrequest(baseUrl, {responseType: "blob"});

        // Wait for the full response
        const file = await request.fetch();

        // Preserve the response type when the payload is empty
        assert.ok(file instanceof Blob);

        // Avoid fabricating bytes
        assert.equal(file.size, 0);

        // Allow consumers to reject the failed download
        assert.equal(request.lastResponse?.status, 404);

    });

    // Prefer explicitly requested bytes even when response metadata suggests JSON
    it("keeps a structured error body in binary mode", async() => {

        // Return a JSON error from a file endpoint
        mock.method(globalThis, "fetch", async() => Response.json({missing: true}, {status: 404}));

        // Preserve the file response for a caller that handles errors separately
        const request = new Crazyrequest(baseUrl, {responseType: "blob"});

        // Decode the original body
        const file = await request.fetch();

        // Avoid applying JSON decoding to a binary request
        assert.ok(file instanceof Blob);

        // Keep the original media type
        assert.equal(file.type, "application/json");

        // Keep the original JSON bytes
        assert.equal(await file.text(), JSON.stringify({missing: true}));

    });

    // Keep MessagePack negotiation independent of binary file downloads
    it("decodes a MessagePack response in automatic mode", async() => {

        // Encode a one-entry map with a boolean value
        const bytes = new Uint8Array([0x81, 0xa2, 0x6f, 0x6b, 0xc3]);

        // Supply the MessagePack header used by API responses
        mock.method(globalThis, "fetch", async() => new Response(bytes, {
            headers: {
                "Content-Type": "application/msgpack"
            }
        }));

        // Preserve the decoded API envelope
        assert.deepEqual(await new Crazyrequest(baseUrl).fetch(), {ok: true});

    });

    // Preserve the existing automatic decoding rules
    it("leaves JSON and text detection unchanged by default", async() => {

        // Serve ordinary API and document responses
        const send = mock.method(globalThis, "fetch", async() => new Response("plain text"));

        // Decode an ordinary document
        assert.equal(await new Crazyrequest(baseUrl).fetch(), "plain text");

        // Return structured data on the next call
        send.mock.mockImplementation(async() => Response.json({ok: true}));

        // Preserve automatic JSON decoding
        assert.deepEqual(await new Crazyrequest(baseUrl).fetch(), {ok: true});

    });

});
