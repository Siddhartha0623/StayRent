import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../providers/auth_provider.dart';
import '../../providers/message_provider.dart';

class ChatScreen extends ConsumerStatefulWidget {
  final String conversationId;
  const ChatScreen({super.key, required this.conversationId});

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _controller = TextEditingController();
  final _scrollController = ScrollController();
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(messageProvider.notifier).fetchMessages(widget.conversationId);
    });
    // Lightweight real-time: poll for new messages while this chat is open.
    _pollTimer = Timer.periodic(const Duration(seconds: 4), (_) => _pollMessages());
  }

  Future<void> _pollMessages() async {
    if (!mounted) return;
    final previous = ref.read(messageProvider).currentMessages.length;
    await ref.read(messageProvider.notifier).fetchMessages(widget.conversationId, silent: true);
    if (!mounted) return;
    if (ref.read(messageProvider).currentMessages.length > previous) {
      _scrollToBottom();
    }
  }

  void _scrollToBottom() {
    if (!_scrollController.hasClients) return;
    Future.delayed(const Duration(milliseconds: 100), () {
      if (_scrollController.hasClients) {
        _scrollController.animateTo(
          _scrollController.position.maxScrollExtent,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeOut,
        );
      }
    });
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _controller.dispose();
    _scrollController.dispose();
    super.dispose();
  }

  int? _getReceiverId() {
    final conversations = ref.read(messageProvider).conversations;
    final currentUser = ref.read(authProvider).user;
    try {
      final convo = conversations.firstWhere(
        (c) => c.id.toString() == widget.conversationId,
      );
      if (currentUser == null) return null;
      return convo.senderId == currentUser.id
          ? convo.receiverId
          : convo.senderId;
    } catch (_) {
      return null;
    }
  }

  void _send() {
    if (_controller.text.trim().isEmpty) return;
    final receiverId = _getReceiverId();
    if (receiverId == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Unable to determine recipient'), backgroundColor: AppColors.error),
      );
      return;
    }
    ref.read(messageProvider.notifier).sendMessage(receiverId, _controller.text.trim());
    _controller.clear();
  }

  @override
  Widget build(BuildContext context) {
    final msgState = ref.watch(messageProvider);
    final currentUser = ref.watch(authProvider).user;
    final receiverId = _getReceiverId();
    final receiverName = msgState.conversations
        .where((c) => c.id.toString() == widget.conversationId)
        .map((c) => c.receiverName)
        .firstOrNull ?? 'Chat';

    return Scaffold(
      appBar: AppBar(title: Text(receiverName)),
      body: Column(
        children: [
          if (receiverId == null && !msgState.loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 8),
              child: Text('Could not load conversation details', style: TextStyle(color: AppColors.error, fontSize: 12)),
            ),
          Expanded(
            child: msgState.loading && msgState.currentMessages.isEmpty
                ? const Center(child: CircularProgressIndicator())
                : msgState.currentMessages.isEmpty
                    ? const Center(child: Text('No messages yet'))
                    : ListView.builder(
                        controller: _scrollController,
                        padding: const EdgeInsets.all(16),
                        itemCount: msgState.currentMessages.length,
                        itemBuilder: (context, i) {
                          final msg = msgState.currentMessages[i];
                          final isMe = msg.senderId == currentUser?.id;
                          return Align(
                            alignment: isMe ? Alignment.centerRight : Alignment.centerLeft,
                            child: Container(
                              margin: const EdgeInsets.only(bottom: 8),
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.75),
                              decoration: BoxDecoration(
                                color: isMe ? AppColors.primary : AppColors.lightGrey,
                                borderRadius: BorderRadius.circular(16),
                              ),
                              child: Text(
                                msg.message,
                                style: TextStyle(color: isMe ? Colors.white : AppColors.dark, fontSize: 14),
                              ),
                            ),
                          );
                        },
                      ),
          ),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: Colors.white,
              boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.05), blurRadius: 10, offset: const Offset(0, -2))],
            ),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _controller,
                    decoration: InputDecoration(
                      hintText: 'Type a message...',
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(24),
                        borderSide: BorderSide.none,
                      ),
                      filled: true,
                      fillColor: AppColors.lightGrey,
                      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                    ),
                    onSubmitted: (_) => _send(),
                  ),
                ),
                const SizedBox(width: 8),
                CircleAvatar(
                  backgroundColor: AppColors.primary,
                  child: IconButton(
                    icon: const Icon(Icons.send, color: Colors.white, size: 20),
                    onPressed: _send,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
