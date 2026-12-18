import { SearchField } from 'heroui-native/search-field';
import { StyleSheet } from 'react-native';

/** The search box of a list. */
export function SearchInput({ label, value, onChange, placeholder }: { label: string; value: string; onChange: (value: string) => void; placeholder?: string }) {
  return (
    <SearchField value={value} onChange={onChange}>
      <SearchField.Group>
        <SearchField.SearchIcon />
        <SearchField.Input placeholder={placeholder ?? label} accessibilityLabel={label} autoCorrect={false} style={styles.input} />
        <SearchField.ClearButton accessibilityLabel="مسح البحث" />
      </SearchField.Group>
    </SearchField>
  );
}

const styles = StyleSheet.create({
  // In a browser: the text box may shrink below its built-in width (about 20 letters, which pushed a 320px
  // screen sideways), and an empty box runs right to left so a long placeholder is cut at its end, not its start.
  input: { minWidth: 0, writingDirection: 'rtl' },
});
