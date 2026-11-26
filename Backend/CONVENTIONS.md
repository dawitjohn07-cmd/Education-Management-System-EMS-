# Existing Project Conventions

This file records conventions that can be observed in the current starter source. The application
does not yet contain enough domain code to infer most EMS-specific patterns.

## Confirmed structure

- Laravel 13 is the API backend under `Backend`; Angular is a separate SPA under `frontend`.
- The API currently exposes one status endpoint. It returns JSON directly, so there is not yet an
  established API resource or response-envelope convention.
- The existing `User` model uses Laravel 13 model attributes for mass assignment and hidden fields,
  plus a `casts()` method.
- Existing migrations use anonymous migration classes and provide reverse `down()` methods.
- The starter tests use PHPUnit test classes. There is not yet a project-specific database reset,
  factory, or API assertion convention.
- Angular uses standalone application configuration and the Angular Router. Feature routes,
  services, and components have not yet been established.

## Not enough code to establish a convention

There are no repeated examples for EMS validation, request classes, controller structure, policies,
service or action classes, Eloquent relationships, authorization scoping, API resources, pagination,
database transactions, or frontend feature organization. New domain code should stay close to
Laravel and Angular defaults until repeated examples establish a project convention.

The `infer-conventions` sweep found no rule candidates meeting its evidence threshold. The Boost
`record-rule` MCP tool is not available in this execution session, so no `.ai/rules` entries were
created.
