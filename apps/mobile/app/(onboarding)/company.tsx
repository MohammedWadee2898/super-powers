import { useState } from 'react';

import { ar } from '@/i18n/ar';
import { isValidCompanyCode, normalizeCompanyCode } from '@/tenant/companyCode';
import { BodyText, Heading, PrimaryKey, Screen, TextInputField } from '@/ui';

/**
 * F01, company code (SCREENS.md). Placeholder: it checks the code's form only;
 * calling GET /tenants/resolve and saving the company come next.
 */
export default function CompanyCodeScreen() {
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);

  function submit() {
    const normalized = normalizeCompanyCode(code);
    setError(isValidCompanyCode(normalized) ? null : ar.companyCode.invalid);
  }

  return (
    <Screen>
      <Heading>{ar.companyCode.title}</Heading>
      <BodyText muted>{ar.companyCode.intro}</BodyText>
      <TextInputField
        label={ar.companyCode.label}
        value={code}
        onChangeText={(value) => {
          setCode(value);
          setError(null);
        }}
        placeholder={ar.companyCode.placeholder}
        error={error}
        ltr
        autoCapitalize="none"
        onSubmitEditing={submit}
      />
      <PrimaryKey onPress={submit} isDisabled={code.trim() === ''}>
        {ar.companyCode.submit}
      </PrimaryKey>
      <BodyText muted>{ar.companyCode.poweredBy}</BodyText>
    </Screen>
  );
}
