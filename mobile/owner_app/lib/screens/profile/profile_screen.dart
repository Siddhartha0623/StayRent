import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../config/constants.dart';
import '../../config/theme.dart';
import '../../providers/auth_provider.dart';
import '../../providers/notification_provider.dart';
import '../../providers/verification_provider.dart';

class ProfileScreen extends ConsumerStatefulWidget {
  const ProfileScreen({super.key});

  @override
  ConsumerState<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends ConsumerState<ProfileScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(verificationProvider.notifier).checkStatus();
      ref.read(notificationProvider.notifier).fetchUnreadCount();
    });
  }

  @override
  Widget build(BuildContext context) {
    final authState = ref.watch(authProvider);
    final user = authState.user;
    final vState = ref.watch(verificationProvider);
    final unreadCount = ref.watch(notificationProvider).unreadCount;
    final showVerified = (vState.verification?.isVerified ?? false) || user?.isVerified == true;

    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: SingleChildScrollView(
        child: Column(
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(24),
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [AppColors.primary, AppColors.primaryDark],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
              ),
              child: Column(
                children: [
                  CircleAvatar(
                    radius: 40,
                    backgroundColor: Colors.white.withValues(alpha: 0.2),
                    child: Text(
                      user?.initials ?? 'O',
                      style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.bold),
                    ),
                  ),
                  const SizedBox(height: 12),
                  Text(user?.fullName ?? 'Owner',
                    style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 4),
                  Text(user?.email ?? '', style: TextStyle(color: Colors.white.withValues(alpha: 0.8), fontSize: 14)),
                  const SizedBox(height: 8),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      if (showVerified)
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: AppColors.secondary.withValues(alpha: 0.3),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: const Row(
                            children: [
                              Icon(Icons.verified, size: 14, color: Colors.white),
                              SizedBox(width: 4),
                              Text('Verified', style: TextStyle(color: Colors.white, fontSize: 12)),
                            ],
                          ),
                        )
                      else
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: AppColors.warning.withValues(alpha: 0.3),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: const Text('Not Verified', style: TextStyle(color: Colors.white, fontSize: 12)),
                        ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 8),
            _menuTile(context, Icons.edit_outlined, 'Edit Profile', () => context.push('/edit-profile')),
            _menuTile(context, Icons.verified_user_outlined, 'Verification', () => context.push('/verification')),
            _menuTile(context, Icons.account_balance_wallet_outlined, 'Wallet', () => context.push('/wallet')),
            _menuTile(context, Icons.credit_card_outlined, 'Subscription', () => context.push('/subscription')),
            _menuTile(context, Icons.star_outline, 'Reviews', () => context.push('/reviews')),
            _menuTile(
              context,
              Icons.notifications_outlined,
              'Notifications',
              () => context.push('/notifications'),
              trailing: Badge(
                isLabelVisible: unreadCount > 0,
                label: Text(unreadCount > 99 ? '99+' : '$unreadCount'),
                child: Icon(Icons.chevron_right, color: AppColors.grey),
              ),
            ),
            _menuTile(context, Icons.business_outlined, 'My Properties', () => context.go('/properties')),
            _menuTile(context, Icons.chat_bubble_outline, 'Messages', () => context.go('/messages')),
            _menuTile(context, Icons.help_outline, 'Help & Support', () => context.push('/help')),
            _menuTile(context, Icons.language, 'Web Page', () {
              _openWebPage();
            }),
            _menuTile(context, Icons.info_outline, 'About StayRent', () {
              showAboutDialog(
                context: context,
                applicationName: 'StayRent Owner',
                applicationVersion: '1.0.0',
                applicationIcon: const Icon(Icons.home_work, size: 40, color: AppColors.primary),
                children: const [
                  Text('StayRent is a property rental management platform that connects property owners with tenants. Manage your properties, bookings, and communications all in one place.'),
                ],
              );
            }),
            _menuTile(context, Icons.logout, 'Logout', () {
              showDialog(
                context: context,
                builder: (ctx) => AlertDialog(
                  title: const Text('Logout'),
                  content: const Text('Are you sure you want to logout?'),
                  actions: [
                    TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
                    TextButton(
                      onPressed: () async {
                        Navigator.pop(ctx);
                        await ref.read(authProvider.notifier).logout();
                        if (context.mounted) context.go('/login');
                      },
                      child: const Text('Logout', style: TextStyle(color: AppColors.error)),
                    ),
                  ],
                ),
              );
            }, isDestructive: true),
            const SizedBox(height: 20),
          ],
        ),
      ),
    );
  }

  Future<void> _openWebPage() async {
    final uri = Uri.parse(ApiConstants.websiteUrl);
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  Widget _menuTile(BuildContext context, IconData icon, String title, VoidCallback onTap, {bool isDestructive = false, Widget? trailing}) {
    return ListTile(
      leading: Icon(icon, color: isDestructive ? AppColors.error : AppColors.dark),
      title: Text(title, style: TextStyle(
        color: isDestructive ? AppColors.error : AppColors.dark,
        fontWeight: FontWeight.w500,
      )),
      trailing: trailing ?? Icon(Icons.chevron_right, color: AppColors.grey),
      onTap: onTap,
    );
  }
}
