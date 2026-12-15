import { Description } from 'heroui-native/description';
import { FieldError } from 'heroui-native/field-error';
import { Input } from 'heroui-native/input';
import { Label } from 'heroui-native/label';
import { TextField } from 'heroui-native/text-field';
import type { TextInputProps } from 'react-native';

export interface TextInputFieldProps {
  label: string;
  value: string;
  onChangeText: (value: string) => void;
  placeholder?: string;
  error?: string | null;
  /** A line under the field (a verdict, a hint). */
  description?: string | null;
  /** Codes, numbers and account numbers are typed left to right even in Arabic. */
  ltr?: boolean;
  autoCapitalize?: TextInputProps['autoCapitalize'];
  keyboardType?: TextInputProps['keyboardType'];
  secureTextEntry?: boolean;
  isDisabled?: boolean;
  multiline?: boolean;
  onSubmitEditing?: () => void;
}

/** A labelled text field with its error under it. */
export function TextInputField({
  label,
  value,
  onChangeText,
  placeholder,
  error,
  description,
  ltr = false,
  autoCapitalize,
  keyboardType,
  secureTextEntry,
  isDisabled = false,
  multiline,
  onSubmitEditing,
}: TextInputFieldProps) {
  return (
    <TextField isInvalid={Boolean(error)} isDisabled={isDisabled}>
      <Label>{label}</Label>
      <Input
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        autoCapitalize={autoCapitalize}
        autoCorrect={false}
        keyboardType={keyboardType}
        secureTextEntry={secureTextEntry}
        multiline={multiline}
        editable={!isDisabled}
        accessibilityLabel={label}
        onSubmitEditing={onSubmitEditing}
        style={ltr ? { writingDirection: 'ltr', textAlign: 'left' } : undefined}
      />
      {description && !error ? <Description>{description}</Description> : null}
      {error ? <FieldError>{error}</FieldError> : null}
    </TextField>
  );
}
