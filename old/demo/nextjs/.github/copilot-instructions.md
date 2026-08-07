# Project Guidelines

Next.js 16 project

## General Naming Conventions

- Use kebab-case for naming all files and folders
- Use shadcn & tailwindcss for components
- Use react-hook-form + zod + zod resolver for forms
- Use custom axios { api } instance from @shared/api for API requests

## File Naming Patterns

- Schema files: `*.schema.ts`
- Service files: `*.service.ts`
- Use case files: `*.usecase.ts`
- Type files: `*.types.ts`
- When a schema file exists, types file is usually redundant since types are exported from schema file via `z.infer`
- When a TSX component has both business logic and UI, split into `*.ui.tsx` for UI part and `*.container.tsx` for business logic
- Use `index.ts` files to export from current folder. You cannot import anything outside current fragment without exporting through `index.ts`
- Type errors through classes and zod
- Always use interface/type for typing component props
- React context should be null by default without noop implementations unless I explicitly request it

## Project Structure

### App Folder

Do not write any components in the app folder, only link through `export * from "xxx"` and `export default from "xxx"`

### Src Folder

All code in src folder

#### Clients

`clients` - client for any API. Currently only ioredis

#### Shadcn

`shadcn` - exclusively components from shadcn installed via shadcn cli, never change their code, only add/remove through shadcn cli
- `cn` utility is in `shadcn/lib/utils.ts`

#### Shared

`shared` - project-level utilities not tied to business/backend API features. Even pagination type should not go into shared because it's a concrete API implementation, and there can be several of them, so this is feature level.

#### Features

`features` - features in their own folders. I have specific conventions for feature architecture that you must follow. Each feature is like a mini project.

## Feature Architecture

### API

`api` - folder for pure API requests to backend. Only validate incoming and outgoing data and provide services. Error typing and their payload is possible, but not handling. All API errors must be thrown outward via throw after typing if such was done.

- `api/schemas` - zod schemas for validating incoming and outgoing data
- `api/services` - API services
- `api/types` - undesirable folder for types without schemas. Not recommended for use
- `api/index.ts` - export everything needed from api folder

### Models

`models` - folder for data models used inside the feature. Each model is stored in its own folder.

- Model folder contains `index.ts`, `<model-name>.schema.ts`
- `models/index.ts` - export everything needed from models folder, usually all models should be exported

### Use Cases

`use-cases` - folder for feature business logic.

- `use-cases/<use-case-name>.usecase.ts` - file with implementation of concrete use case. For example, can wrap service and handle errors, set cookies, etc. Or calculate product prices considering discounts - business logic
- `use-cases/index.ts` - export everything needed from use-cases folder, usually all use cases should be exported

### Hooks

`hooks` - folder for custom hooks related to the feature

### State

`state` - folder containing provider or multiple providers. `<provider-root>` is `/state` folder when there's one provider or `/state/<provider-name>` if there are several. 

Provider file should be in `<provider-root>/<provider-name>-provider.tsx` and must export:
- `type <ProviderName>ContextState`
- `<ProviderName>Context`
- `<ProviderName>Provider`
- `use<ProviderName>Context`

Large logically coherent chunks of TSX code from provider should be extracted into hooks next to provider - `<provider-root>/hooks/use-xxx.ts`. If you discover that a type is used both in provider and in its hook, extract it to `<provider-root>/types.ts`. 

Provider is a client component and cannot fetch data independently on server side. If provider state strongly affects visible UI, initial state should be obtained on server side. In this case, create `<provider-root>/get-server-data.ts` file that will export async function `get<ProviderName>ServerData` which will return initial state for provider. Where provider is called, get initial state by calling this function and pass it to provider through props.

### Components

`components` - folder with feature components. Has subfolders pages, widgets, atoms.

Example architecture:

```
src/features/auth/components/
├── pages
│   ├── index.ts
│   ├── login
│   │   ├── index.ts
│   │   ├── login-page.container.tsx
│   │   └── login-page.ui.tsx
│   └── register
│       ├── index.ts
│       ├── register-page.container.tsx
│       └── register-page.ui.tsx
└── widgets
    ├── login-form
    │   ├── index.ts
    │   ├── login-form.container.tsx
    │   ├── login-form.schema.ts
    │   └── login-form.ui.tsx
    └── register-form
        ├── index.ts
        ├── register-form.container.tsx
        ├── register-form.schema.ts
        └── register-form.ui.tsx
```

### Guards

`guards` - optional folder with components or just functions responsible for protection. For example, auth guard and not auth guard.
