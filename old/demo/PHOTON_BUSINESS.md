# Photon Business Idea

## Product thesis

Photon is not just a page constructor. It is a package-first editing framework where:

- Laravel packages produce structured website manifests.
- Next.js packages render and edit those manifests on the real website surface.
- The editor lives inside the website itself instead of inside a disconnected admin clone.
- Public visitors see a polished normal website, while admins unlock editing without leaving that surface.
- The anonymous website shell and the admin shell are different states of one product, not two disconnected experiences.

The end-state is closer to a lightweight product framework than to a single feature package.

## Core promise

An admin opens the real Next.js site, enters editing mode, and the site becomes interactive in-place.

There are two editing stages:

1. Content Editor
   Text, descriptions, buttons, images and similar fields become live controls directly inside the page.

2. Builder
   The page compresses into a canvas.
   Left panel: searchable block palette.
   Right panel: deep inspector with properties.
   The live page keeps rendering the actual blocks while drag-and-drop, selection and structural edits happen around it.

## Why this matters

Traditional CMS builders create too much duplication:

- backend owns one model
- frontend owns a second rendering layer
- admin UI owns a third disconnected editor

Photon reduces that split:

- backend emits manifest contracts
- frontend renders the same contracts publicly
- editor enhances the same runtime with content and builder chrome

This matters especially for teams that ship many content domains, campaign sites or listing surfaces and do not want to rebuild the same editing stack per project.

## Package strategy

### NPM

- `@init/photon`
  Foundation runtime, registry, editing primitives, manifest types, modes, workspaces and generic SDK helpers.

- `@init/photon-nextjs`
  Optional Next.js adapter above the core package.

- `@init/photon-base-kit`
  Base integration kit that ships real blocks, themes and starter profile presets.

Future examples:

- `@init/publication-photon`
- `@init/parties-listing-photon`

### Composer

- `init/photon`
  Foundation Laravel package with manifest DTOs, document registry and integration registry.

- `init/photon-base-kit`
  Example backend integration package that registers one module and one demo document.

Future examples:

- `init/publication-photon`
- `init/parties-listing-photon`

## Operating model

Backend packages should not know how Next.js renders.
Frontend packages should not know how Laravel stores data.
They meet in a shared manifest contract.

That contract should be:

- small
- stable
- package-friendly
- versionable
- easy to inspect as JSON

## MVP goals reached in this repo

- a live Next.js showcase with `preview`, `content` and `builder` modes
- public-vs-admin runtime separation on the same website surface
- package-driven npm runtime and demo integration kit
- package-driven PHP foundation and demo integration
- horizontal and nested layout composition with sticky rail support
- staged media workflow that can grow into full editorial/product media operations
- manual/docs that explain how to extend the system

## Long-term direction

- persistence adapters for database-backed documents
- authenticated admin gating with fine-grained permissions
- richer field system and stronger editorial/media workflows
- reusable domain kits for publications, listings, landing pages and custom business entities
- a real package ecosystem where domain teams ship installable block kits instead of patching one monolith
- install-time or runtime discovery for block packages where practical
