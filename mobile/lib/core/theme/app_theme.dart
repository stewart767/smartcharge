import 'package:flutter/material.dart';

class AppTheme {
  // Brand & dark surfaces
  static const Color navy950 = Color(0xFF060E1A);
  static const Color navy900 = Color(0xFF0B1628);
  static const Color navy800 = Color(0xFF13243F);
  static const Color forestDark = Color(0xFF063729);
  static const Color forestMid = Color(0xFF0B4F3A);

  // Vibrant electric green accents
  static const Color smartGreen = Color(0xFF10B981);
  static const Color smartGreenDark = Color(0xFF059669);
  static const Color electricLime = Color(0xFF22C55E);
  static const Color mintSoft = Color(0xFFECFDF5);
  static const Color mintBorder = Color(0xFFA7F3D0);

  // Clean light surfaces
  static const Color surfaceLight = Color(0xFFF6F8FA);
  static const Color cardWhite = Color(0xFFFFFFFF);
  static const Color inputFill = Color(0xFFF1F5F9);
  static const Color borderSubtle = Color(0xFFE2E8F0);
  static const Color textPrimary = Color(0xFF0F172A);
  static const Color textMuted = Color(0xFF64748B);

  // Soft pastel quick-action cards (inspired by modern mobility super-apps)
  static const Color pastelMint = Color(0xFFE7F8EE);
  static const Color pastelAmber = Color(0xFFFEF5E7);
  static const Color pastelPurple = Color(0xFFF3EEFF);
  static const Color pastelBlue = Color(0xFFEBF4FF);

  static ThemeData get lightTheme {
    return ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(
        seedColor: smartGreen,
        primary: navy900,
        secondary: smartGreen,
        surface: cardWhite,
      ),
      scaffoldBackgroundColor: surfaceLight,
      appBarTheme: const AppBarTheme(
        backgroundColor: surfaceLight,
        foregroundColor: textPrimary,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(
          color: textPrimary,
          fontSize: 18,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.3,
        ),
      ),
      cardTheme: CardThemeData(
        color: cardWhite,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: const BorderSide(color: borderSubtle, width: 1),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: inputFill,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: borderSubtle, width: 1),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: smartGreen, width: 1.5),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: navy900,
          foregroundColor: Colors.white,
          elevation: 0,
          padding: const EdgeInsets.symmetric(horizontal: 22, vertical: 15),
          textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(28),
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: navy900,
          side: const BorderSide(color: borderSubtle, width: 1.2),
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
          textStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(28),
          ),
        ),
      ),
    );
  }
}
