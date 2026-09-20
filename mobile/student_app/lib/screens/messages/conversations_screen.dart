import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../providers/message_provider.dart';
import '../../models/conversation.dart';
import '../../utils/formatters.dart';
import '../../widgets/avatar_widget.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class ConversationsScreen extends ConsumerStatefulWidget {
  const ConversationsScreen({super.key});

  @override
  ConsumerState<ConversationsScreen> createState() => _ConversationsScreenState();
}

class _ConversationsScreenState extends ConsumerState<ConversationsScreen> {
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    // Lightweight real-time: poll for new conversations/unread updates.
    _pollTimer = Timer.periodic(const Duration(seconds: 6), (_) {
      if (mounted) {
        ref.read(messageProvider.notifier).fetchConversations(silent: true);
      }
    });
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final msgState = ref.watch(messageProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Messages'),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back_ios),
          onPressed: () => context.pop(),
        ),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(messageProvider.notifier).fetchConversations(),
        child: msgState.isLoadingConversations && msgState.conversations.isEmpty
            ? ListView.builder(
                itemCount: 5,
                itemBuilder: (_, __) => LoadingShimmer.listItem(),
              )
            : msgState.conversations.isEmpty
                ? const EmptyState(
                    icon: Icons.chat_bubble_outline,
                    title: 'No Conversations',
                    message: 'Start a conversation by messaging a property owner.',
                  )
                : ListView.separated(
                    itemCount: msgState.conversations.length,
                    separatorBuilder: (_, __) => const Divider(
                      height: 1,
                      indent: 76,
                    ),
                    itemBuilder: (context, index) {
                      final conv = msgState.conversations[index];
                      return _buildConversationTile(context, conv);
                    },
                  ),
      ),
    );
  }

  Widget _buildConversationTile(BuildContext context, Conversation conv) {
    return ListTile(
      onTap: () => context.push('/chat/${conv.id}'),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      leading: Stack(
        children: [
          AvatarWidget(
            imageUrl: conv.otherUserPhoto,
            name: conv.otherUserName,
            radius: 24,
          ),
          if (conv.unreadCount > 0)
            Positioned(
              right: 0,
              top: 0,
              child: Container(
                padding: const EdgeInsets.all(4),
                decoration: const BoxDecoration(
                  color: AppColors.error,
                  shape: BoxShape.circle,
                ),
                child: Text(
                  '${conv.unreadCount}',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 10,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ),
        ],
      ),
      title: Text(
        conv.otherUserName,
        style: GoogleFonts.poppins(
          fontWeight: conv.unreadCount > 0 ? FontWeight.w600 : FontWeight.w500,
        ),
      ),
      subtitle: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (conv.propertyName != null)
            Text(
              conv.propertyName!,
              style: const TextStyle(fontSize: 11, color: AppColors.primary),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          Text(
            conv.lastMessage ?? 'No messages yet',
            style: TextStyle(
              color: conv.unreadCount > 0
                  ? Theme.of(context).textTheme.bodyMedium?.color
                  : Theme.of(context).textTheme.bodySmall?.color,
              fontWeight: conv.unreadCount > 0 ? FontWeight.w500 : FontWeight.normal,
            ),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
        ],
      ),
      trailing: conv.lastMessageTime != null
          ? Text(
              Formatters.timeAgo(conv.lastMessageTime!),
              style: TextStyle(
                fontSize: 11,
                color: conv.unreadCount > 0
                    ? AppColors.primary
                    : Theme.of(context).textTheme.bodySmall?.color,
              ),
            )
          : null,
    );
  }
}
