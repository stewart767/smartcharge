import 'package:flutter/material.dart';

class AppTheme {
  static const Color navy950 = Color(0xFF060E1A);
  static const Color navy900 = Color(0xFF0A1628);
  static const Color navy800 = Color(0xFF11223D);
  static const Color smartGreen = Color(0xFF10B981);
  static const Color smartGreenDark = Color(0xFF059669);
  static const Color surfaceLight = Color(0xFFF8FAFC);

  static ThemeData get lightTheme {
    return ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(
        seedColor: smartGreen,
        primary: navy900,
        secondary: smartGreen,
        surface: Colors.white,
      ),
      scaffoldBackgroundColor: surfaceLight,
      appBarTheme: const AppBarTheme(
        backgroundColor: navy900,
        foregroundColor: Colors.white,
        elevation: 0,
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: navy900,
          foregroundColor: Colors.white,
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(10),
          ),
        ),
      ),
    );
  }
}
