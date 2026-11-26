# RankPulse interface components

RankPulse uses small, local Web Components styled with Polaris design principles. They are **RankPulse components**, not Shopify's official `<s-*>` elements. Official Polaris Web Components target Shopify App Home and its App Bridge setup; this standalone Laravel app keeps its existing Hostinger deployment path and serves its assets directly.

| Element | Purpose | Native behavior retained |
| --- | --- | --- |
| `<rp-app-shell>` | Responsive sidebar, backdrop, Escape handling, focus return | Ordinary links and buttons |
| `<rp-navigation>` | Current-page state for sidebar and project tabs | Anchor navigation |
| `<rp-field>` | Filled and touched-invalid states | Input, select, textarea validation and submission |
| `<rp-segmented>` | Selected date-range state | GET form buttons |
| `<rp-site-image>` | Uploaded logo, site favicon, then letter fallback | Decorative image beside project text |

`public/css/ui-components.css` owns the accent, focus, input, error, and navigation tokens. Inputs have visible labels, stronger borders and placeholders, a blue keyboard focus ring, a red invalid state after interaction, and a distinct disabled state. The sidebar highlights the current page with both color and `aria-current`. The mobile sidebar is inert while closed and returns focus to its trigger after dismissal.

The desktop sidebar has a light gray surface and an explicit collapse button. The compact view keeps the project switcher and every navigation destination available with text labels exposed to assistive technology and hover titles. Its preference is stored in browser local storage across page navigation. At mobile widths, the existing full-width drawer takes precedence and retains Escape dismissal and focus return. The Add keywords and Add prompts project cards use plain outline icons without colored icon tiles.

The elements use light DOM so Laravel forms, browser validation, and existing page JavaScript keep working. No npm build or Shopify account is required. Add new component behavior in `public/js/ui-components.js`; add component styling in the shared stylesheets rather than inline page rules. Keep ordinary HTML controls inside the components for accessibility and progressive rendering.

The project switcher's **Add New URL** button opens a native `<dialog>` with project name and website URL fields. The dialog closes on Cancel or Escape, returns focus to the switcher or mobile menu, and reopens with field errors after a failed submission. The existing `/sites` creation form remains available on the Projects page.

Project images first use a privately stored upload when present. Otherwise the browser requests the site's favicon through Google's favicon endpoint, then tries the site's conventional icon paths, then leaves the letter fallback. This lookup requires no API key but is best-effort and depends on third-party availability; the upload is the reliable option. The browser sends the project domain to the favicon endpoint. Uploaded images live on the local storage disk, are limited to PNG/JPG/WebP at 1 MB, and use a workspace-authorized image route so no public storage symlink is needed.
