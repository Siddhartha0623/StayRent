import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';

class HelpSupportScreen extends StatelessWidget {
  const HelpSupportScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Help & Support',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Frequently Asked Questions',
              style: GoogleFonts.poppins(
                fontSize: 18,
                fontWeight: FontWeight.w600,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 16),
            _buildFaqItem(
              context,
              question: 'How do I accept a service request?',
              answer:
                  'Go to Available Requests to see new jobs in your area. Tap on a request to view details, then tap "Accept" to claim the job. You\'ll receive the customer\'s contact details.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I mark a job as complete?',
              answer:
                  'Open the service request from My Requests, and tap "Mark Complete" once you\'ve finished the work. The customer will be prompted to leave a review.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I update my availability?',
              answer:
                  'Go to Profile > Availability to set your working hours and days. Keeping your availability up to date helps you receive more relevant service requests.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I view my earnings?',
              answer:
                  'Navigate to the Earnings tab to see your total earnings, pending payments, and payment history. Tap "View History" for a detailed breakdown.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I manage my service listings?',
              answer:
                  'Go to Profile > Edit Profile to update your service categories, descriptions, pricing, and service images. Keep your profile updated to attract more customers.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I communicate with customers?',
              answer:
                  'Use the Messages tab to chat with customers. You can discuss job details, timing, and any special requirements before and during the service.',
            ),
            const SizedBox(height: 24),
            Text(
              'Need More Help?',
              style: GoogleFonts.poppins(
                fontSize: 18,
                fontWeight: FontWeight.w600,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              'If your question isn\'t covered above, you can reach out to our support team.',
              style: GoogleFonts.poppins(
                fontSize: 14,
                color: AppColors.textSecondary,
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: () {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('Support email: support@stayrent.com')),
                  );
                },
                icon: const Icon(Icons.support_agent, color: AppColors.primary),
                label: const Text('Contact Support'),
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildFaqItem(
    BuildContext context, {
    required String question,
    required String answer,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border),
      ),
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          tilePadding: const EdgeInsets.symmetric(horizontal: 16),
          childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          title: Text(
            question,
            style: GoogleFonts.poppins(
              fontSize: 15,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          iconColor: AppColors.primary,
          children: [
            Text(
              answer,
              style: GoogleFonts.poppins(
                fontSize: 14,
                color: AppColors.textSecondary,
                height: 1.5,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
