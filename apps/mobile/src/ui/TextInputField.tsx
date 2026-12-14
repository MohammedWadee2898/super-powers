import { FieldError, Input, Label, TextField } from 'heroui-native';
import type { TextInputProps } from 'react-native';

export interface TextInputFieldProps {
  label: string;
  value: string;
  onChangeText: (value: string) => void;
  placeholder?: string;
  error?: string | null;
  /** Codes, numbers and account numbers are typed left to right even in Arabic. */
  ltr?: boolean;
  autoCapitalize?: TextInputProps['autoCapitalize'];
  onSubmitEditing?: () => void;
}

/** A labelled text field with its error under it. */
export function TextInputField({ label, value, onChangeText, placeholder, error, ltr = false, autoCapitalize, onSubmitEditing }: TextInputFieldProps) {
  return (
    <TextField isInvalid={Boolean(error)}>
      <Label>{label}</Label>
      <Input
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        autoCapitalize={autoCapitalize}
        autoCorrect={false}
        accessibilityLabel={label}
        onSubmitEditing={onSubmitEditing}
        style={ltr ? { writingDirection: 'ltr', textAlign: 'left' } : undefined}
      />
      {error ? <FieldError>{error}</FieldError> : null}
    </TextField>
  );
}
