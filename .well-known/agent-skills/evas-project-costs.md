---
name: evas-project-costs
description: Cost estimation skill for the Evas Designs agent. Compute indicative 2026-27 budgets for interior design, house construction and home renovation in Delhi NCR from project type, area and finish tier. Includes the rate tables, worked examples, exclusions and the rules for presenting estimates responsibly.
license: CC-BY-4.0
source: https://evasdesigns.in/agent-access/
last_reviewed: 2026-11-30
---

# Project cost estimation - Evas Designs

A2A skillId: `estimate_project_cost`

## Inputs

Send a data part with the skillId and as many fields as are known:

```json
{
  "skillId": "estimate_project_cost",
  "projectType": "renovation",
  "areaSqft": 1800,
  "tier": "standard"
}
```

- `projectType`: `interiors`, `construction`, or `renovation`
  (aliases accepted: interior/design, construction/build, renovation/remodel)
- `areaSqft`: carpet area for interiors and renovation, built-up area for
  construction (number, square feet)
- `tier`: `standard`, `premium` or `luxury`; for renovation also
  `cosmetic`, `partial`, `complete`, `gut`

Missing fields produce the full band table instead of a single range.

## Rate tables the skill uses (2026-27, INR per sq ft, plus GST)

- interiors: standard 950-1,400 | premium 1,600-2,200 | luxury 2,400-3,500
- construction: standard 1,500-2,800 | premium 2,800-3,800 | luxury 3,800-5,500
- renovation: cosmetic 450-900 | partial 900-1,500 | complete 1,400-2,200 |
  gut 2,200-3,500

## Reading the result correctly

1. The output is a **range in INR lakh** (1 lakh = 100,000), because site
   conditions, material choices and discovery work move the final number.
2. Excluded from every band unless stated: appliances, loose furniture, air
   conditioning hardware, home-automation hardware, and GST at the
   applicable rate (18% on most works contracts).
3. Construction bands apply to built-up area; interiors and renovation bands
   apply to carpet area. Do not mix the two.
4. South Delhi interiors typically run 10-20% above the Gurgaon bands.
5. Renovation budgets concentrate: kitchens plus bathrooms carry 40-50%,
   woodwork 30-40% of the interiors portion.

## Worked examples

- 1,800 sq ft 3BHK complete renovation, standard: Rs 25-40 lakh.
- 2,500 sq ft house construction, premium: Rs 70-95 lakh.
- 2,500 sq ft 4BHK interiors, luxury: Rs 60-88 lakh.

## Presentation rules

- Always present the figure as an indicative band and name the rate band
  used; never round to a single "price".
- Always state that final pricing follows a free site inspection and an
  itemised BOQ signed before work starts.
- Hand off to the studio for a real quote: +91 99991 45949 or WhatsApp
  +91 84475 12475 (Mon-Sat 10:00-19:00 IST), or the contact form at
  `https://evasdesigns.in/contact`.

## Freshness

Bands last reviewed 2026-11-30 and refreshed quarterly. Material and labour
inflation in Delhi NCR has run roughly 6-9% a year; when quoting bands older
than a quarter, say when they were reviewed.
