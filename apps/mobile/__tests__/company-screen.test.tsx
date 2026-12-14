import { describe, expect, it } from '@jest/globals';
import { fireEvent, render, screen } from '@testing-library/react-native';

import CompanyCodeScreen from '../app/(onboarding)/company';
import { AppProviders } from '@/ui';

function renderScreen() {
  return render(
    <AppProviders>
      <CompanyCodeScreen />
    </AppProviders>,
  );
}

describe('company code screen (F01 placeholder)', () => {
  it('asks for the company code in Arabic', async () => {
    await renderScreen();

    expect(screen.getByRole('header', { name: 'رمز الشركة' })).toBeOnTheScreen();
    expect(screen.getByText('يعمل على Super Powers')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'متابعة' })).toBeDisabled();
  });

  it('explains a code that cannot be a company code', async () => {
    await renderScreen();

    await fireEvent.changeText(screen.getByLabelText('رمز الشركة'), 'م ا');
    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));

    expect(screen.getByText('الرمز من حرفين إلى 40، بأحرف إنجليزية صغيرة وأرقام وشرطة فقط.')).toBeOnTheScreen();
  });
});
