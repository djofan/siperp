import unittest
from prepare_import import parse_dump, rows


class LiteralImportTest(unittest.TestCase):
    def test_literals_preserve_identifiers_decimals_quotes_and_embedded_sql(self):
        actual = list(rows("('0012',9000000000000,NULL,'O\\'Brien; DROP TABLE users;', 'baris\\nbaru'),('2',1,NULL,'a''b','c');"))
        self.assertEqual(actual[0], ['0012', '9000000000000', None, "O'Brien; DROP TABLE users;", 'baris\nbaru'])
        self.assertEqual(actual[1][3], "a'b")

    def test_nonliteral_sql_is_rejected(self):
        for value in ['(NOW());', '(1+1);', '(0x1234);', "('unfinished)"]:
            with self.assertRaises(ValueError):
                list(rows(value))

    def test_credentials_and_sessions_are_not_exported(self):
        tables = ['muzakkis', 'incomes', 'fund_types', 'programs', 'zakat_types', 'users', 'sessions']
        schema = '\n'.join(f'CREATE TABLE `{table}` (\n `id` int,\n `value` text\n) ENGINE=InnoDB;' for table in tables)
        sql = schema + "\nINSERT INTO `users` VALUES (1,'private-credential');\nINSERT INTO `muzakkis` VALUES ('001','Muzakki uji');"
        result = parse_dump(sql)
        self.assertNotIn('users', result)
        self.assertNotIn('sessions', result)
        self.assertEqual(result['muzakkis'][0], {'id': '001', 'value': 'Muzakki uji'})

    def test_misaligned_columns_are_rejected(self):
        schema = '\n'.join(f'CREATE TABLE `{table}` (\n `id` int\n) ENGINE=InnoDB;' for table in ['muzakkis', 'incomes', 'fund_types', 'programs', 'zakat_types'])
        with self.assertRaises(ValueError):
            parse_dump(schema + "\nINSERT INTO `muzakkis` VALUES ('1','extra');")


if __name__ == '__main__':
    unittest.main()
