# ADR-002: Router Integration over PSR-7 Requests Carrying an Operation

## Status

Accepted — V4.0.0 (revises the tarball's ADR-002 of 2026-03-03)

## Date

2026-11-28

## Context

GraphQL serves every operation from one endpoint; what differs is the
kind of operation. kariricode/router matches `(method, uri)` pairs and
lets protocols add request normalizers that map their requests to
pseudo-methods, as kariricode/sse (`SSE`), kariricode/websocket and
kariricode/grpc do.

The tarball's `GraphQLNormalizer` claimed any object with an
`operationType()` method or an `operationType` property, mapped every
operation to a fixed endpoint whatever the request path, and implemented
the router's interface without requiring the router. Nothing kept a
mutation from arriving over GET, which a link or an image can make a
browser send across sites; GraphQL over HTTP forbids it.

### Prior Art

- kariricode/router 4.1 `RequestNormalizer` and `NormalizedRequest`; its
  ADR-002 accepts `object` parameters for normalizers.
- kariricode/sse `SseNormalizer`: PSR-7 requests, request path,
  `UnsupportedRequestException` from `normalize()`.
- GraphQL over HTTP: GET requests must not execute mutations.

## Decision

- `GraphQLNormalizer` claims a PSR-7 `ServerRequestInterface` whose
  attribute `GraphQLNormalizer::ATTRIBUTE` (the `Operation` class name)
  holds a parsed `Operation`: the middleware that parses the body sets
  it.
- It maps the operation to `GRAPHQL_QUERY`, `GRAPHQL_MUTATION` or
  `GRAPHQL_SUBSCRIPTION` (`OperationType::routerMethod()`) and the
  request path, `/` for an empty one.
- It does not claim a mutation from any method but POST; such a request
  falls to the HTTP normalizer, where no GraphQL route matches it.
- `normalize()` throws `UnsupportedRequestException` (2680) for a
  request `canNormalize()` rejects.
- `kariricode/router` and `psr/http-message` are runtime requirements;
  only `Integration\` imports them, which the conformance suite checks.

## Consequences

### Positive

- GraphQL routes sit beside HTTP routes with the router's middleware,
  method-not-allowed handling and cache; several GraphQL endpoints can
  coexist under their own paths.
- Cross-site mutations over GET are refused before any handler runs.

### Negative

- The pseudo-methods have no HTTP meaning; HTTP middleware must not
  treat them as HTTP methods.
- Parsing happens before routing, in a middleware the application
  provides.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep duck typing on `operationType` | any object could be claimed; no type to test against |
| Read the operation kind from the raw body | the normalizer would parse GraphQL text (ADR-001) |
| A fixed endpoint for all operations | the request path is the router's to match |
| Suggest the router instead of requiring it | the normalizer implements its interface and cannot load without it |

## References

- kariricode/router RequestNormalizer and ADR-002; kariricode/sse ADR-001.
- GraphQL over HTTP, GET: https://graphql.github.io/graphql-over-http/draft/#sec-GET
- OWASP ASVS 5.0 V3.5 (browser origin separation).
- ADR-001.
