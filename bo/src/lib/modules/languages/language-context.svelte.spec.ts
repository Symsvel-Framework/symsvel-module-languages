import { get } from 'svelte/store';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { page } from 'vitest/browser';
import { render } from 'vitest-browser-svelte';
import { boApi } from '../../api/session';
import { localizedApiPath, setTranslationLanguage, setUiLanguage, translationLanguage, uiLanguage } from '../../api/locales';
import TranslationPage from './routes/languages/translations/+page.svelte';

vi.mock('../../api/session', () => ({ boApi: vi.fn() }));

const requests: string[] = [];
const rows = [
  { iso_code: 'fr', name: 'Français', active: true, pre_open: false, primary: true },
  { iso_code: 'en', name: 'English', active: false, pre_open: true, primary: false }
];

beforeEach(() => {
  requests.length = 0;
  setUiLanguage('fr');
  setTranslationLanguage(null);
  vi.mocked(boApi).mockImplementation(async (path) => {
    const url = new URL(localizedApiPath(path), 'https://example.test');
    requests.push(url.pathname + url.search);
    if (url.pathname === '/apibo/languages/available') return { data: rows } as never;
    if (url.pathname.endsWith('/csv-capabilities')) return { data: {} } as never;
    if (url.pathname.endsWith('/modules')) return { data: {
      language: url.searchParams.get('language'), total: 1, translated: 1, missing: 0, percent: 100,
      modules: [{ module: 'admins', total: 1, translated: 1, missing: 0, percent: 100, scopes: ['bo'] }]
    } } as never;
    if (url.pathname === '/apibo/languages/translations') return { data: [{
      scope: 'bo', translation_key: 'admins.example', language: url.searchParams.get('language'),
      value: 'Example', description: null, fallback_value: 'Example', missing_translation: false
    }] } as never;
    throw new Error('Unexpected request: ' + path);
  });
});

afterEach(() => {
  vi.clearAllMocks();
  setUiLanguage(null);
  setTranslationLanguage(null);
});

describe('assembled Languages translation context', () => {
  it('initializes the native store before requests and keeps UI language unchanged when selecting a pre-open language', async () => {
    render(TranslationPage);
    const selector = page.getByRole('button', { name: 'Langue de traduction' });
    await expect.element(selector).toBeEnabled();
    expect(get(translationLanguage)).toBe('fr');
    expect(requests).toContain('/apibo/languages/translations/modules?language=fr&ui_lang=fr&translation_lang=fr');
    await selector.click();
    await page.getByRole('option', { name: /English/ }).click();
    await expect.poll(() => requests).toContain('/apibo/languages/translations/modules?language=en&ui_lang=fr&translation_lang=en');
    expect(get(translationLanguage)).toBe('en');
    expect(get(uiLanguage)).toBe('fr');
    await page.getByRole('button', { name: /admins/ }).click();
    await page.getByRole('button', { name: 'Éditer', exact: true }).click();
    await expect.element(selector).toBeDisabled();
    await page.getByRole('button', { name: 'Annuler', exact: true }).click();
    await expect.element(selector).toBeEnabled();
  });

  it('retains the selected language across editorial screens if available', async () => {
    setTranslationLanguage('en');
    render(TranslationPage);
    await expect.element(page.getByRole('button', { name: 'Langue de traduction' })).toBeEnabled();
    expect(requests).toContain('/apibo/languages/translations/modules?language=en&ui_lang=fr&translation_lang=en');
    expect(get(translationLanguage)).toBe('en');
  });
});
