import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../theme/app_theme.dart';

class AppLocale {
  static const String _prefKey = 'smartcharge_locale';
  static final ValueNotifier<String> current = ValueNotifier<String>('en');

  static bool get isSwahili => current.value == 'sw';

  static Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getString(_prefKey);
      if (saved == 'en' || saved == 'sw') {
        current.value = saved!;
      }
    } catch (_) {
      // Ignore storage errors in widget tests
    }
  }

  static Future<void> setLocale(String code) async {
    if (code != 'en' && code != 'sw') return;
    current.value = code;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefKey, code);
    } catch (_) {
      // Ignore storage errors in widget tests
    }
  }

  static Future<void> toggle() => setLocale(isSwahili ? 'en' : 'sw');
}

class AppStrings {
  static const Map<String, Map<String, String>> _dict = {
    'en': {
      'good_morning': 'Good morning,',
      'good_afternoon': 'Good afternoon,',
      'good_evening': 'Good evening,',
      'welcome_back': 'Welcome back',
      'charge_smarter': 'Charge Smarter.\nRide Further.',
      'login_subtitle': 'Sign in to access EV charging, battery swaps, or your Agent station wallet.',
      'phone_label': 'Phone Number (+255...)',
      'password_label': 'Password',
      'forgot_password': 'Forgot Password?',
      'sign_in': 'Sign In',
      'signing_in': 'Signing in...',
      'create_account': 'Create Customer or Agent Account',
      'find_and_charge': 'Find & Charge',
      'your_ev_today': 'Your EV Today',
      'hero_desc': 'Scan an Agent Box QR and pay instantly with M-Pesa, Mixx, or Airtel Money.',
      'scan_and_charge': 'Scan & Charge →',
      'what_do_you_need': 'What do you need today?',
      'start_charge': 'Start Charge',
      'quote_and_pay': 'Quote & Pay',
      'nearby_boxes': 'Nearby Boxes',
      'find_closest': 'Find closest',
      'scan_qr_code': 'Scan QR Code',
      'camera_scanner': 'Camera scanner',
      'my_receipts': 'My Receipts',
      'history_kwh': 'History & kWh',
      'station_availability': 'Station Availability',
      'refresh': 'Refresh',
      'charge': 'Charge',
      'receipts': 'Receipts',
      'profile': 'Profile',
      'earnings': 'Earnings',
      'station': 'Station',
      'wallet_balance': 'Wallet Balance',
      'withdraw': 'Withdraw',
      'edit_profile': 'Edit Profile',
      'save_changes': 'Save Changes',
      'sign_out': 'Sign Out',
      'language': 'App Language',
      'live_charging': 'Live Charging',
      'awaiting_payment': 'Awaiting Mobile Money Confirmation',
      'charging_in_progress': 'Charging in Progress',
      'charging_completed': 'Charging Completed',
      'view_receipt': 'View Receipt',
      'refresh_status': 'Refresh Status',
    },
    'sw': {
      'good_morning': 'Habari za asubuhi,',
      'good_afternoon': 'Habari za mchana,',
      'good_evening': 'Habari za jioni,',
      'welcome_back': 'Karibu tena',
      'charge_smarter': 'Chaji Kisasa.\nSafiri Mbali.',
      'login_subtitle': 'Ingia kuchaji chombo chako, kubadilisha betri, au kusimamia pochi ya Wakala.',
      'phone_label': 'Namba ya Simu (+255...)',
      'password_label': 'Nenosiri',
      'forgot_password': 'Umesahau Nenosiri?',
      'sign_in': 'Ingia',
      'signing_in': 'Inaingia...',
      'create_account': 'Fungua Akaunti ya Mteja au Wakala',
      'find_and_charge': 'Tafuta na Chaji',
      'your_ev_today': 'Chombo Chako Leo',
      'hero_desc': 'Changanua QR ya Agent Box na ulipe papo hapo kwa M-Pesa, Mixx, au Airtel Money.',
      'scan_and_charge': 'Changanua & Chaji →',
      'what_do_you_need': 'Unahitaji huduma gani leo?',
      'start_charge': 'Anza Kuchaji',
      'quote_and_pay': 'Bei & Malipo',
      'nearby_boxes': 'Vituo vya Karibu',
      'find_closest': 'Tafuta karibu',
      'scan_qr_code': 'Changanua QR',
      'camera_scanner': 'Kamera ya QR',
      'my_receipts': 'Stakabadhi',
      'history_kwh': 'Historia & kWh',
      'station_availability': 'Upatikanaji wa Vituo',
      'refresh': 'Onyesha upya',
      'charge': 'Chaji',
      'receipts': 'Stakabadhi',
      'profile': 'Wasifu',
      'earnings': 'Mapato',
      'station': 'Kituo',
      'wallet_balance': 'Salio la Pochi',
      'withdraw': 'Toa Pesa',
      'edit_profile': 'Hariri Wasifu',
      'save_changes': 'Hifadhi Mabadiliko',
      'sign_out': 'Toka',
      'language': 'Lugha ya Programu',
      'live_charging': 'Kuchaji Moja kwa Moja',
      'awaiting_payment': 'Inasubiri Uthibitisho wa Malipo',
      'charging_in_progress': 'Kuchaji Kunaendelea',
      'charging_completed': 'Kuchaji Kumekamilika',
      'view_receipt': 'Angalia Stakabadhi',
      'refresh_status': 'Sasisha Hali',
    },
  };

  static String t(String key) {
    final lang = AppLocale.current.value;
    return _dict[lang]?[key] ?? _dict['en']?[key] ?? key;
  }
}

class LanguageTogglePill extends StatelessWidget {
  final bool darkSurface;

  const LanguageTogglePill({super.key, this.darkSurface = false});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLocale.current,
      builder: (context, lang, _) {
        return Container(
          padding: const EdgeInsets.all(3),
          decoration: BoxDecoration(
            color: darkSurface ? Colors.white.withValues(alpha: 0.12) : AppTheme.inputFill,
            borderRadius: BorderRadius.circular(24),
            border: Border.all(
              color: darkSurface ? Colors.white24 : AppTheme.borderSubtle,
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              _chip('en', 'EN', lang == 'en'),
              _chip('sw', 'SW', lang == 'sw'),
            ],
          ),
        );
      },
    );
  }

  Widget _chip(String code, String label, bool active) {
    return GestureDetector(
      onTap: () => AppLocale.setLocale(code),
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 160),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
        decoration: BoxDecoration(
          color: active ? AppTheme.smartGreen : Colors.transparent,
          borderRadius: BorderRadius.circular(20),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 11,
            fontWeight: FontWeight.w800,
            color: active
                ? AppTheme.navy950
                : (darkSurface ? Colors.white70 : AppTheme.textMuted),
          ),
        ),
      ),
    );
  }
}
