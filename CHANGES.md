# Changes to resources/views/pdf/birth/form.twig

## ALTCHA Script Tag Update

### Problem
Line 14 of `resources/views/pdf/birth/form.twig` was an empty line. The ALTCHA widget SDK was being loaded dynamically via JavaScript from `https://cdn.altcha.org/widget/altcha-widget.js`, but there was no static script tag in the HTML.

### Solution
Added a static ALTCHA script tag at line 14:

```html
<script async defer src="https://cdn.jsdelivr.net/gh/altcha-org/altcha/dist/main/altcha.min.js" type="module"></script>
```

### Changes Made
1. **Line 14**: Added `<script async defer src="https://cdn.jsdelivr.net/gh/altcha-org/altcha/dist/main/altcha.min.js" type="module"></script>` - loads the ALTCHA library as a native ES module

2. **Removed dynamic widget loader**: Eliminated the `(async function(){ ... })()` block that dynamically created and appended a `<script>` element to load `altcha-widget.js` from a different CDN. This was redundant and could cause conflicts.

3. **Removed unused `initAltchaWidget` function**: The function that initialized the ALTCHA widget instance is no longer needed since the static script tag handles library loading.

### Functionality Preserved
- ALTCHA challenge fetching via `initCaptcha()` from `/birth/bdris/init` endpoint
- Manual token input field (`#altchaInput`) for pasting solved tokens
- ALTCHA status display (`#altchaBlock`)
- Server-side verification via `/birth/bdris/submit`
- All other form functionality remains unchanged

### Rationale
The manual token input was already documented as the "primary method" in the original code comments ("Widget SDK may not load in all environments; manual token input remains the primary method"). The static script tag now provides the ALTCHA library while maintaining the manual token input as the reliable fallback.