import 'dart:async';
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../services/auth_service.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';

class OtpVerificationScreen extends StatefulWidget {
  final String phone;
  const OtpVerificationScreen({super.key, required this.phone});

  @override
  State<OtpVerificationScreen> createState() => _OtpVerificationScreenState();
}

class _OtpVerificationScreenState extends State<OtpVerificationScreen> {
  final _otpControllers = List.generate(6, (_) => TextEditingController());
  final _focusNodes = List.generate(6, (_) => FocusNode());
  bool _isLoading = false;
  bool _isSending = false;
  int _resendCountdown = 0;
  Timer? _timer;
  String? _error;

  final _authService = AuthService();

  @override
  void initState() {
    super.initState();
    _sendOtp();
  }

  @override
  void dispose() {
    for (final c in _otpControllers) { c.dispose(); }
    for (final f in _focusNodes) { f.dispose(); }
    _timer?.cancel();
    super.dispose();
  }

  void _startResendTimer(int seconds) {
    _resendCountdown = seconds;
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) { t.cancel(); return; }
      setState(() {
        _resendCountdown--;
        if (_resendCountdown <= 0) { t.cancel(); }
      });
    });
  }

  String get _otpCode => _otpControllers.map((c) => c.text).join();

  Future<void> _sendOtp() async {
    setState(() { _isSending = true; _error = null; });
    try {
      final data = await _authService.sendOtp(phone: widget.phone);
      if (mounted) {
        final resendIn = data['resend_in'] as int? ?? 30;
        _startResendTimer(resendIn);
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('OTP sent to ${widget.phone}'),
            backgroundColor: AppColors.success,
            behavior: SnackBarBehavior.floating,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        setState(() { _error = e.toString(); });
      }
    } finally {
      if (mounted) { setState(() { _isSending = false; }); }
    }
  }

  Future<void> _verifyOtp() async {
    final code = _otpCode;
    if (code.length != 6) {
      setState(() { _error = 'Please enter the full 6-digit code'; });
      return;
    }
    setState(() { _isLoading = true; _error = null; });
    try {
      await _authService.verifyOtp(phone: widget.phone, otp: code);
      if (mounted) {
        Navigator.of(context).pop({'phone': widget.phone, 'otp': code});
      }
    } catch (e) {
      if (mounted) {
        setState(() { _error = e.toString(); });
        for (final c in _otpControllers) { c.clear(); }
        _focusNodes[0].requestFocus();
      }
    } finally {
      if (mounted) { setState(() { _isLoading = false; }); }
    }
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.of(context).size;
    return Scaffold(
      body: Container(
        width: double.infinity,
        height: double.infinity,
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [AppColors.primary, AppColors.primaryDark, Color(0xFF0B1120)],
            stops: [0.0, 0.35, 1.0],
          ),
        ),
        child: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 24),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(height: size.height * 0.06),
                _buildHeader(),
                const SizedBox(height: 40),
                _buildOtpCard(),
                const SizedBox(height: 32),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildHeader() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: Colors.white.withValues(alpha: 0.15),
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: Colors.white.withValues(alpha: 0.2)),
          ),
          child: const Icon(Icons.sms_rounded, size: 36, color: Colors.white),
        ),
        const SizedBox(height: 24),
        Text(
          'Verify Phone',
          style: GoogleFonts.poppins(
            fontSize: 32, fontWeight: FontWeight.bold, color: Colors.white, height: 1.2,
          ),
        ),
        const SizedBox(height: 8),
        Text(
          'Enter the 6-digit code sent to ${widget.phone}',
          style: GoogleFonts.poppins(
            fontSize: 15, color: Colors.white.withValues(alpha: 0.7),
          ),
        ),
      ],
    );
  }

  Widget _buildOtpCard() {
    return Container(
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(24),
        boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.15), blurRadius: 30, offset: const Offset(0, 10))],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Enter OTP',
            style: GoogleFonts.poppins(
              fontSize: 22, fontWeight: FontWeight.bold, color: AppColors.textPrimaryLight,
            ),
          ),
          const SizedBox(height: 24),
          _buildOtpInput(),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: GoogleFonts.poppins(fontSize: 13, color: AppColors.error)),
          ],
          const SizedBox(height: 24),
          CustomButton(
            text: 'Verify OTP',
            isLoading: _isLoading,
            onPressed: _verifyOtp,
            width: double.infinity,
            height: 52,
            borderRadius: 14,
          ),
          const SizedBox(height: 16),
          Center(
            child: _resendCountdown > 0
                ? Text(
                    'Resend OTP in ${_resendCountdown}s',
                    style: GoogleFonts.poppins(fontSize: 14, color: AppColors.textHintLight),
                  )
                : TextButton(
                    onPressed: _isSending ? null : _sendOtp,
                    child: Text(
                      'Resend OTP',
                      style: GoogleFonts.poppins(
                        fontSize: 14, fontWeight: FontWeight.w600, color: AppColors.primary,
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildOtpInput() {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceEvenly,
      children: List.generate(6, (i) {
        return SizedBox(
          width: 48,
          height: 56,
          child: TextField(
            controller: _otpControllers[i],
            focusNode: _focusNodes[i],
            textAlign: TextAlign.center,
            keyboardType: TextInputType.number,
            maxLength: 1,
            style: GoogleFonts.poppins(fontSize: 22, fontWeight: FontWeight.bold),
            decoration: InputDecoration(
              counterText: '',
              contentPadding: EdgeInsets.zero,
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(12),
                borderSide: BorderSide(color: AppColors.borderLight),
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(12),
                borderSide: const BorderSide(color: AppColors.primary, width: 2),
              ),
            ),
            onChanged: (v) {
              setState(() { _error = null; });
              if (v.length == 1 && i < 5) {
                _focusNodes[i + 1].requestFocus();
              } else if (v.isEmpty && i > 0) {
                _focusNodes[i - 1].requestFocus();
              }
              if (_otpCode.length == 6) {
                _verifyOtp();
              }
            },
          ),
        );
      }),
    );
  }
}
