enum UserRole { customer, agent, unknown }

class AuthUser {
  final String uuid;
  final String name;
  final String phone;
  final String? email;
  final UserRole role;
  final bool phoneVerified;

  const AuthUser({
    required this.uuid,
    required this.name,
    required this.phone,
    this.email,
    required this.role,
    required this.phoneVerified,
  });

  factory AuthUser.fromJson(Map<String, dynamic> json) {
    final type = (json['user_type'] as String?) ?? '';
    final role = switch (type) {
      'customer' => UserRole.customer,
      'agent' => UserRole.agent,
      _ => UserRole.unknown,
    };

    return AuthUser(
      uuid: (json['uuid'] as String?) ?? '',
      name: (json['name'] as String?) ?? '',
      phone: (json['phone'] as String?) ?? '',
      email: json['email'] as String?,
      role: role,
      phoneVerified: (json['phone_verified'] as bool?) ?? false,
    );
  }
}
