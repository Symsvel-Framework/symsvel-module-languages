import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const source = readFileSync(new URL('./routes/languages/translations/+page.svelte', import.meta.url), 'utf8');
const styles = source.split('<style>')[1];

describe('languages BO form design system', () => {
  it('uses the host primitives without overriding native specialized controls', () => {
    expect(source).toContain('bo-form');
    expect(source).toContain('bo-label');
    expect(source).toContain('bo-control');
    expect(source).toMatch(/<input\s+type="file"/);
    expect(source).toMatch(/<input\s+type="checkbox"/);
    expect(styles).not.toContain("input:not([type='checkbox'])");
  });
});

describe('languages BO page hierarchy', () => {
  for (const route of ["languages","languages/translations"]) {
    it('uses the host page hierarchy on ' + route, () => {
      const page = readFileSync(new URL('./routes/' + route + '/+page.svelte', import.meta.url), 'utf8');
      expect(page).toMatch(/class="[^"]*\bbo-page\b/);
      expect(page).toContain('bo-page-heading');
      expect(page).toMatch(/<h1\s+class="bo-page-title"/);
      expect(page).toMatch(/<p\s+class="bo-page-description"/);
      expect(page).not.toMatch(/max-width:\s*(?:1160|1200|1400|1440)px/);
      if (route === 'languages/translations') expect(page).toContain('bo-page-wide');
      else expect(page).not.toContain('bo-page-wide');
    });
  }
});
