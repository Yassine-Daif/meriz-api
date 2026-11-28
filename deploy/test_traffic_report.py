import importlib.util
from pathlib import Path
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('traffic', Path(__file__).with_name('traffic-report.py'))
traffic = importlib.util.module_from_spec(spec)
spec.loader.exec_module(traffic)


class TrafficPrivacyTest(unittest.TestCase):
    def line(self, path):
        return '203.0.113.12 - - [20/Oct/2026:12:00:00 +0000] "GET '+path+' HTTP/2.0" 200 123 "https://example.com/private?token=referer-secret" "Mozilla/5.0"'

    def test_verification_links_and_referrer_tokens_are_removed(self):
        _, line = traffic.sanitized(self.line('/api/email/verify/123/secret-hash?signature=secret-query'))
        self.assertNotIn('secret', line)
        self.assertNotIn('/private', line)
        self.assertIn('https://example.com/', line)
        self.assertIn('/api/email/action', line)

    def test_personal_identifiers_are_not_exported_as_page_paths(self):
        _, line = traffic.sanitized(self.line('/api/users/alice%40example.com/documents/af201b19-2000-4000-8000-abcdef123456'))
        self.assertNotIn('alice', line)
        self.assertNotIn('af201b19', line)
        self.assertIn('/api/users/:id/documents/:id', line)

    def test_countries_are_ranked_across_continents(self):
        report = {'countries': {'data': [
            {'items': [{'data': 'FR France', 'hits': {'count': 2}}]},
            {'items': [{'data': 'US United States', 'hits': {'count': 8}}]},
        ]}}
        self.assertEqual(traffic.rows(report, 'countries', True)[0]['label'], 'US United States')

    def test_invalid_lines_do_not_become_visits(self):
        self.assertIsNone(traffic.sanitized('invalid log entry'))

    def test_midnight_uses_the_french_calendar_day(self):
        stamp, line = traffic.sanitized(self.line('/').replace('20/Oct/2026:12:00:00', '19/Oct/2026:23:30:00'))
        self.assertEqual(stamp.day, 20)
        self.assertIn('[20/Oct/2026:01:30:00 +0200]', line)

    def test_live_visitors_count_distinct_people_of_the_last_hour_without_robots(self):
        now = traffic.dt.datetime(2026, 10, 20, 14, 30, tzinfo=traffic.TIMEZONE)

        def at(time, ip='203.0.113.12', agent='Mozilla/5.0'):
            line = self.line('/').replace('20/Oct/2026:12:00:00 +0000', '20/Oct/2026:'+time+' +0200')
            return traffic.sanitized(line.replace('203.0.113.12', ip).replace('"Mozilla/5.0"', '"'+agent+'"'))

        records = [
            at('14:00:00'), at('14:10:00'),                   # la même personne, deux fois
            at('14:20:00', ip='198.51.100.7'),                 # une autre
            at('14:25:00', agent='Googlebot/2.1'),             # un robot
            at('13:00:00', ip='192.0.2.1'),                    # plus d'une heure
        ]
        self.assertEqual(traffic.live_visitors(records, now), 2)

    def test_peak_hours_count_api_calls_by_paris_weekday_and_hour(self):
        def at(stamp, path='/api/me', agent='Mozilla/5.0'):
            line = self.line(path).replace('20/Oct/2026:12:00:00', stamp)
            return traffic.sanitized(line.replace('"Mozilla/5.0"', '"'+agent+'"'))

        records = [
            at('20/Oct/2026:12:00:00'), at('20/Oct/2026:12:30:00'),   # mardi, 14 h à Paris
            at('19/Oct/2026:22:30:00'),                               # mardi, 0 h 30 à Paris
            at('20/Oct/2026:12:00:00', path='/api/status'),           # appel de service
            at('20/Oct/2026:12:00:00', path='/broadcasting/auth'),
            at('20/Oct/2026:12:00:00', agent='Googlebot/2.1'),
        ]
        grid = traffic.peak_hours(records)
        self.assertEqual(len(grid), 7)
        self.assertEqual(grid[1][14], 2)
        self.assertEqual(grid[1][0], 1)
        self.assertEqual(sum(map(sum, grid)), 3)

    def test_last_backup_reads_the_last_complete_line(self):
        with tempfile.TemporaryDirectory() as folder:
            journal = Path(folder)/'journal.txt'
            self.assertIsNone(traffic.last_backup(journal))
            journal.write_text('2026-11-08T13:54:18+00:00 base 32769 o, prive 7562 o\n'
                               '2026-11-28T19:33:52+00:00 base 122663 o, prive 8324 o\nligne abimee\n', encoding='utf8')
            self.assertEqual(traffic.last_backup(journal),
                             {'at': '2026-11-28T19:33:52+00:00', 'base': 122663, 'private': 8324})


if __name__ == '__main__':
    unittest.main()
