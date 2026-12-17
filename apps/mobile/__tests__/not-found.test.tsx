import { describe, expect, it } from '@jest/globals';
import { render, screen } from '@testing-library/react-native';

import NotFoundScreen from '../app/+not-found';
import { formatMoney } from '@/money/amounts';
import { AppProviders } from '@/ui';

describe('an address the app has no screen for', () => {
  it('says so in Arabic and offers the way home', async () => {
    await render(
      <AppProviders>
        <NotFoundScreen />
      </AppProviders>,
    );

    expect(screen.getByRole('header', { name: 'الصفحة غير موجودة' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'العودة إلى الرئيسية' })).toBeOnTheScreen();
    expect(screen.queryByText(/Unmatched|Sitemap/)).toBeNull();
  });

  it('writes money as the website does: decimals only when there are any', () => {
    expect([formatMoney(5421), formatMoney('1255.5'), formatMoney(0)]).toEqual(['5,421', '1,255.50', '0']);
  });
});
