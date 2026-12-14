import { Typography } from 'heroui-native';
import type { ReactNode } from 'react';

import { tokens } from './tokens';

/** The screen's title. */
export function Heading({ children }: { children: ReactNode }) {
  return (
    <Typography.Heading type="h3" accessibilityRole="header" className={tokens.font.bold}>
      {children}
    </Typography.Heading>
  );
}

/** A section's title. */
export function Subheading({ children }: { children: ReactNode }) {
  return (
    <Typography.Heading type="h5" accessibilityRole="header" className={tokens.font.medium}>
      {children}
    </Typography.Heading>
  );
}

/** Body copy; `muted` for secondary lines, `small` for details. */
export function BodyText({ children, muted = false, small = false }: { children: ReactNode; muted?: boolean; small?: boolean }) {
  return (
    <Typography.Paragraph type={small ? 'body-sm' : 'body'} color={muted ? 'muted' : 'default'} className={tokens.font.regular}>
      {children}
    </Typography.Paragraph>
  );
}
