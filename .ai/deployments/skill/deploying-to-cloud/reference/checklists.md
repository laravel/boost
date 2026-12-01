# Checklists for Multi-Step Operations

Use these checklists when performing complex setups. Copy the relevant checklist and track progress as you go.

## Full environment setup (app + database + cache + domain)

```
- [ ] Create or select the application
- [ ] Create the environment
- [ ] Provision the database (`database-cluster:create` then `database:create`)
- [ ] Provision the cache (`cache:create`)
- [ ] Attach both (`environment:update {environment} --database-id=<id> --cache-id=<id> -n --force`)
- [ ] Set environment variables (`environment:variables`)
- [ ] Create and attach any secrets (`secret:create` then `environment-secret:attach`)
- [ ] Create and attach any buckets (`bucket:create`, then `environment:update --bucket-keys`)
- [ ] Attach custom domain (`domain:create` then `domain:verify`)
- [ ] Deploy (`deploy -n`, which waits for the deployment to finish)
- [ ] Verify the deployment is live
```

## New app from scratch

```
- [ ] Confirm with the user: `ship` creates billable infrastructure
- [ ] Identify the stack and read its deploy guide (see SKILL.md, Know The Stack First)
- [ ] Run `cloud ship -n` with required options
- [ ] Check how the deployment ended (`ship` hands off to `deploy`, which waits for it)
- [ ] Set environment variables if needed
- [ ] Verify the app is accessible
```

## Adding a database to an existing environment

```
- [ ] Check existing database clusters (`database-cluster:list --json -n`)
- [ ] Create a new cluster if needed (`database-cluster:create --json -n`)
- [ ] Create the database on the cluster (`database:create --json -n`)
- [ ] Attach it (`environment:update {environment} --database-id=<id> -n --force`), which injects the connection variables
- [ ] Redeploy so the environment picks them up
```

## Adding a cache to an existing environment

```
- [ ] Check existing caches (`cache:list --json -n`)
- [ ] Create the cache (`cache:create --json -n`)
- [ ] Attach it (`environment:update {environment} --cache-id=<id> -n --force`), which injects the connection variables
- [ ] Redeploy so the environment picks them up
```

## Sending email with Resend

```
- [ ] Check for verified sending domains (`resend:domains --status=verified --json -n`)
- [ ] If there are none, send the user to the dashboard to connect Resend and verify a domain
- [ ] Attach Resend (`resend:attach {environment} --from-address=... --json -n`)
- [ ] Laravel: install `resend/resend-laravel` if it is missing. Other stacks: read `RESEND_API_KEY` with Resend's SDK
- [ ] Commit and redeploy (`deploy -n`)
```

## Custom domain setup

```
- [ ] Pick the www redirect: `none` for a subdomain; ask the user for an apex
- [ ] Create the domain (`domain:create --name=<domain> --www-redirect=<strategy> --json -n`)
- [ ] Get DNS records to configure (`domain:get --json -n`)
- [ ] Tell the user to add the DNS records at their registrar
- [ ] Verify the domain (`domain:verify -n`)
- [ ] Confirm verification passed
```
