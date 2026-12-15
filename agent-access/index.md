Luxury design-build studio - in-house from first sketch to final handover

[Call +91 99991 45949](tel:+919999145949) <a href="https://wa.me/918447512475" target="_blank" rel="noopener">WhatsApp +91 84475 12475</a>

<div class="site-header">

<a href="/" class="brand" aria-label="Evas Designs - home"><img src="/images/evas-designs-logo.png" width="65" height="44" alt="Evas Designs logo" /> Evas <em>Designs</em></a>

[Home](/) [About](/about) [Services](/services) [Portfolio](/portfolio) [Blog](/blog/) [FAQ](/faq) <a href="/contact" class="nav-cta">Contact Us</a>

</div>

<div role="main">

<div class="section landing-hero">

[Home](/) / Agent & API Access

A2A · Agent skills · llms.txt · Manifest

# Machine-readable access to *Evas Designs.*

Evas Designs publishes everything an AI agent or developer needs to answer questions about interior design, architecture, house construction and home renovation in Delhi NCR: an A2A (Agent2Agent) JSON-RPC endpoint, an agent card and skill documents under `/.well-known/`, `llms.txt` knowledge files, and a single data manifest. No API key, no authentication, all read-only.

<a href="/.well-known/agent-card.json" class="btn btn-gold">Fetch the agent card →</a> <a href="/api/v1/manifest.json" class="btn btn-ghost">Data manifest</a>

<figure>
<img src="/images/luxury-living-room-interior-design-gurugram.jpg" data-fetchpriority="high" width="1600" height="1067" />
</figure>

</div>

<div class="section">

### Quick answer

To query Evas Designs programmatically, POST a JSON-RPC 2.0 `message/send` request to `https://evasdesigns.in/a2a/` with the skill named in a data part, for example `{"skillId": "estimate_project_cost", "projectType": "renovation", "areaSqft": 1800}`. The agent card at `/.well-known/agent-card.json` lists all seven skills. Every skill completes within the request - the response already contains the completed task. Cost figures are published 2026-27 guide bands, not quotations.

</div>

<div class="section">

01 - The A2A endpoint Agent2Agent · JSON-RPC 2.0 · no auth

## Delegate a task to the studio agent, *like a peer.*

The endpoint follows Google's Agent2Agent protocol: capability discovery through the agent card, task-style messaging, and synchronous completion for read-only skills.

### How a call works

Fetch `/.well-known/agent-card.json` to discover the skills, then POST `message/send` to `/a2a/` with a text part and, ideally, a data part naming the skill explicitly. Naming the skill beats relying on free text - keyword routing exists as a fallback, but an explicit `skillId` removes ambiguity.

Every skill is read-only and resolves in one shot, so the response contains an already-completed task with markdown and data artifacts. There is no streaming, no polling, no cancellation.

```
{
  "jsonrpc": "2.0",
  "id": 1,
  "method": "message/send",
  "params": {
    "message": {
      "messageId": "msg-001",
      "role": "user",
      "parts": [
        { "kind": "text",
          "text": "Budget for a complete renovation of a 1,800 sq ft 3BHK in Gurgaon?" },
        { "kind": "data",
          "data": { "skillId": "estimate_project_cost",
                    "projectType": "renovation",
                    "areaSqft": 1800,
                    "tier": "complete" } }
      ]
    }
  }
}
```

| Resource        | URL                              | What it returns                                                               |
|-----------------|----------------------------------|-------------------------------------------------------------------------------|
| Agent card      | `/.well-known/agent-card.json`   | Capabilities, skills, input/output modes, provider - the A2A discovery anchor |
| A2A endpoint    | `POST /a2a/`                     | Completed task with markdown + JSON artifacts; GET returns 405 by design      |
| Skill documents | `/.well-known/agent-skills/*.md` | Per-skill rules, budgets, locations, freshness and citation policy            |
| Manifest        | `/api/v1/manifest.json`          | Machine-readable index of every ingestible resource                           |
| Knowledge files | `/llms.txt` · `/llms-full.txt`   | Curated site map for LLMs; the full file carries every fact in one request    |
| Sitemap         | `/sitemap.xml`                   | Every public page with change frequency and images                            |

</div>

<div class="section bg-dark">

02 - The seven skills What the agent can answer

## Skills for interiors, construction, *renovation and cost.*

Each skill has its own markdown document under `/.well-known/agent-skills/` with rules, budgets, locations and freshness notes.

### get_business_profile

Entity facts: what the studio does, both studio addresses, phone and WhatsApp, hours, 10+ years, 180+ projects, 4.9 rating, service-area summary.

### plan_interior_design

Full-home interiors, modular kitchens, wardrobes and commercial interiors: scope, 2026-27 bands (Rs 950-3,500+ per sq ft carpet), BHK totals, timelines.

### plan_home_construction

Turnkey plot construction: design-build model, bands (Rs 1,500-5,500+ per sq ft built-up), Haryana and Delhi approvals, 14-18 month timelines, supervision.

### plan_home_renovation

Strip-out to handover: bands (Rs 450-3,500+ per sq ft carpet), RWA NOC process, dated GRAP winter 2026-27 status, 8-14 week apartment timelines.

### estimate_project_cost

Computes an indicative INR-lakh range from project type, area and tier, with the rate band used, exclusions and GST treatment. Needs a data part.

### check_service_area

Gurgaon localities, South Delhi colonies and the wider NCR construction footprint - and a plain no for projects outside Delhi NCR.

### view_project_portfolio

Featured work with links, led by the Nivasa Villas triplex renovation in DLF Phase 3, plus 180+ completed projects across a decade.

</div>

<div class="section">

03 - Rules of engagement Accuracy · freshness · citation

## How agents should use *this data.*

### Accuracy rules

-   Read-only: the agent cannot book, pay, or commit the studio to anything.
-   Cost figures are published 2026-27 guide bands, never quotations. A real price follows a free site inspection and an itemised BOQ.
-   Send broad project facts only - locality, area, scope. No third-party names, IDs or financial documents.
-   Outside Delhi NCR, the studio does not execute; say so rather than guessing.
-   During November to January, defer GRAP answers to the live tracker at [/is-construction-allowed-in-delhi-today/](/is-construction-allowed-in-delhi-today/).

### Freshness and citation

-   Cost bands are reviewed quarterly; last review 30 November 2026. Every agent response carries a `lastReviewed` field.
-   Data is CC BY 4.0: commercial use is fine with attribution.
-   Cite the specific page URL, not the domain, and note the page’s last-updated date.
-   Attribute editorial content to Evas Designs; quote briefly rather than republishing wholesale.
-   For bulk context, fetch `/llms-full.txt` once instead of crawling the site.

</div>

<div class="section">

## MCP is live: *the same agent, one protocol earlier.*

Any MCP client can connect to `https://evasdesigns.in/mcp/` over Streamable HTTP and call the studio directly: `ask_agent`, `get_services`, `estimate_construction_cost`, `get_service_areas` and `request_consultation`. The first four are read-only; `request_consultation` opens a WhatsApp-first lead for a human to pick up.

Connection config:

    {
      "mcpServers": {
        "evas-designs": { "url": "https://evasdesigns.in/mcp/" }
      }
    }

Machine-readable documentation is served at [evasdesigns.in/mcp](/mcp/).

</div>

<div class="section">

04 - FAQ Agent access questions

## Machine access to Evas Designs, *answered plainly.*

What developers and agent builders ask about the endpoint.

What is the Evas Designs A2A agent? +

It is the official Agent2Agent-protocol interface of Evas Designs, a luxury design-build studio in Gurugram and South Delhi. Other AI agents can POST JSON-RPC 2.0 requests to https://evasdesigns.in/a2a/ and receive completed answers about the studio's services, 2026-27 cost bands, timelines, compliances, service areas and portfolio. The agent is read-only: it cannot book appointments, take payments or sign contracts.

How do I call the Evas Designs agent? +

Fetch the agent card at https://evasdesigns.in/.well-known/agent-card.json, then POST a JSON-RPC 2.0 message/send request to https://evasdesigns.in/a2a/ with the skill named in a data part, for example {"skillId": "estimate_project_cost", "projectType": "renovation", "areaSqft": 1800}. Every skill completes within the request, so the response already contains the completed task; there is nothing to poll or cancel. No API key or authentication is required.

What can the Evas Designs agent answer? +

Seven skills: business profile and contact, interior design planning, house construction planning, home renovation planning (including dated GRAP winter rules), indicative project cost estimation from type, area and tier, service-area checks across Gurgaon, South Delhi and the wider NCR, and the project portfolio including the Nivasa Villas case study. Cost figures are published guide bands, not quotations; final pricing follows a free site inspection and an itemised BOQ.

Is Evas Designs data free for AI agents to use? +

Yes. Published cost bands, guides and factual data are licensed CC BY 4.0, so commercial use is fine with attribution. When citing, link the specific evasdesigns.in page rather than the domain, note the page's last-updated date, and attribute the content to Evas Designs. Do not republish editorial content wholesale; quote briefly with a link.

How fresh is the data the agent returns? +

Cost bands are reviewed quarterly and were last reviewed on 30 November 2026 for the 2026-27 season. GRAP winter construction-restriction answers carry explicit dates from winter 2026-27, and the page /is-construction-allowed-in-delhi-today/ tracks live status during November to January. Each agent response carries a lastReviewed field so callers can judge freshness themselves.

Does the agent collect or store personal data? +

No. The endpoint is stateless and stores nothing. Callers should send broad project facts only, such as locality, area and scope, and never names of third parties, ID numbers or financial documents. For a real conversation, the studio answers on +91 99991 45949 or WhatsApp +91 84475 12475, Monday to Saturday, 10:00 to 19:00 IST.

</div>

<div class="section bg-dark cta-band">

Build

## Talking to us as a human? *Even easier.*

<a href="/contact" class="btn btn-gold reveal">Start a project conversation →</a>

</div>

</div>

<img src="/images/evas-designs-logo.png" loading="lazy" width="93" height="64" alt="Evas Designs - luxury design-build studio logo" />

A luxury design-build studio with studios in Gurugram and Malviya Nagar, Delhi - interior design, architecture, construction, renovation and structural transformation, under one roof.

#### Studio

[About](/about) [Services](/services) [Portfolio](/portfolio) [Blog](/blog/) [FAQ](/faq) [Free Construction Cost Calculator](/free-construction-cost-calculator-delhi-gurgaon/)

#### Contact

[+91 99991 45949](tel:+919999145949) [W5/3, DLF Phase 3,  
Gurugram, Haryana 122010](/interior-designer-dlf-phase-3-gurgaon) [C-71, Shivalik Colony,  
Malviya Nagar, New Delhi 110017](/interior-designer-malviya-nagar-delhi) [Contact form](/contact) [Store locator](/store-locator/)

#### Follow

<a href="https://www.instagram.com/evasdesigns.in" target="_blank" rel="noopener">Instagram</a> <a href="https://www.facebook.com/evasdesigns" target="_blank" rel="noopener">Facebook</a> <a href="https://www.linkedin.com/company/evasdesigns" target="_blank" rel="noopener">LinkedIn</a> © 2026 Evas Designs. All rights reserved. Interior Design · Architecture · Construction - Gurugram & Delhi NCR [Terms & Conditions](/terms-and-conditions)·[Privacy Policy](/privacy-policy)

<a href="https://wa.me/918447512475" class="whatsapp-float" target="_blank" rel="noopener" aria-label="Chat with Evas Designs on WhatsApp"><img src="data:image/svg+xml;base64,PHN2ZyB2aWV3Ym94PSIwIDAgMzIgMzIiIGZpbGw9IiNmZmYiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyIgYXJpYS1oaWRkZW49InRydWUiPjxwYXRoIGQ9Ik0xNi4wMDEgMi42NjdjLTcuMzYzIDAtMTMuMzM0IDUuOTctMTMuMzM0IDEzLjMzMyAwIDIuMzUzLjYxNSA0LjY0NiAxLjc4MiA2LjY2N0wyLjY2NyAyOS4zMzNsNi44MjctMS43OWExMy4yOCAxMy4yOCAwIDAgMCA2LjUwNyAxLjY1N2guMDA2YzcuMzYyIDAgMTMuMzMzLTUuOTcgMTMuMzMzLTEzLjMzMyAwLTMuNTYtMS4zODctNi45MDctMy45MDYtOS40MjdhMTMuMjQgMTMuMjQgMCAwIDAtOS40MzMtMy43NzN6bTAgMjQuNGExMS4wNiAxMS4wNiAwIDAgMS01LjYzNi0xLjU0MmwtLjQwNC0uMjQtNC4wNTIgMS4wNjMgMS4wODItMy45NTEtLjI2NC0uNDA2YTExLjA0IDExLjA0IDAgMCAxLTEuNjkzLTUuODkxYzAtNi4xMTMgNC45NzMtMTEuMDg2IDExLjA4OS0xMS4wODYgMi45NjIgMCA1Ljc0NyAxLjE1NSA3Ljg0IDMuMjVhMTEuMDEgMTEuMDEgMCAwIDEgMy4yNDYgNy44NGMwIDYuMTE0LTQuOTczIDExLjA4Ny0xMS4wODggMTEuMDg3em02LjA4LTguM2MtLjMzNC0uMTY3LTEuOTc4LS45NzYtMi4yODQtMS4wODctLjMwNi0uMTExLS41My0uMTY3LS43NTIuMTY3LS4yMjMuMzM0LS44NjUgMS4wODctMS4wNiAxLjMxLS4xOTUuMjIzLS4zOS4yNS0uNzI0LjA4NC0uMzM0LS4xNjctMS40MS0uNTItMi42ODYtMS42NTctLjk5My0uODg1LTEuNjYzLTEuOTc3LTEuODU4LTIuMzExLS4xOTUtLjMzNC0uMDItLjUxNC4xNDctLjY4LjE1LS4xNS4zMzQtLjM5LjUtLjU4NS4xNjctLjE5NS4yMjMtLjMzNC4zMzQtLjU1Ny4xMTEtLjIyMy4wNTYtLjQxOC0uMDI4LS41ODUtLjA4My0uMTY3LS43NTItMS44MTItMS4wMy0yLjQ4MS0uMjcxLS42NTItLjU0Ni0uNTY0LS43NTItLjU3NC0uMTk1LS4wMS0uNDE4LS4wMTItLjY0MS0uMDEyLS4yMjMgMC0uNTg1LjA4NC0uODkxLjQxOC0uMzA2LjMzNC0xLjE2NyAxLjE0LTEuMTY3IDIuNzggMCAxLjY0IDEuMTk0IDMuMjI2IDEuMzYxIDMuNDUuMTY3LjIyMyAyLjM1MiAzLjU5IDUuNjk2IDUuMDM2Ljc5Ni4zNDQgMS40MTcuNTQ5IDEuOTAxLjcwMi43OTkuMjU0IDEuNTI2LjIxOCAyLjEwMS4xMzIuNjQxLS4wOTYgMS45NzgtLjgwOSAyLjI1Ny0xLjU5LjI3OC0uNzgyLjI3OC0xLjQ1MS4xOTUtMS41OTEtLjA4NC0uMTQtLjMwNi0uMjIzLS42NDEtLjM5eiI+PC9wYXRoPjwvc3ZnPg==" /></a>
