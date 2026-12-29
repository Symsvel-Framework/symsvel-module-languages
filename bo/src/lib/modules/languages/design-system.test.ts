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
