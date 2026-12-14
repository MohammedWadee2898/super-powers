import { SearchField } from 'heroui-native';

/** The search box of a list. */
export function SearchInput({ label, value, onChange, placeholder }: { label: string; value: string; onChange: (value: string) => void; placeholder?: string }) {
  return (
    <SearchField value={value} onChange={onChange}>
      <SearchField.Group>
        <SearchField.SearchIcon />
        <SearchField.Input placeholder={placeholder ?? label} accessibilityLabel={label} autoCorrect={false} />
        <SearchField.ClearButton accessibilityLabel="مسح البحث" />
      </SearchField.Group>
    </SearchField>
  );
}
