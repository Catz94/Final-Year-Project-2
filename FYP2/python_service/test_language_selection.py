import unittest

from fastapi import HTTPException
from app import select_supported_language


class LanguageSelectionTest(unittest.TestCase):
    def test_ranks_supported_languages(self):
        self.assertEqual(select_supported_language([("de", 0.40), ("ms", 0.35), ("en", 0.20), ("zh", 0.05)]), ("ms", 0.35))

    def test_rejects_strong_unsupported_detection(self):
        with self.assertRaises(HTTPException) as error:
            select_supported_language([("ko", 0.95), ("en", 0.02), ("ms", 0.01), ("zh", 0.02)])
        self.assertEqual(error.exception.status_code, 422)

    def test_rejects_missing_candidates(self):
        with self.assertRaises(HTTPException):
            select_supported_language([])


if __name__ == '__main__':
    unittest.main()
