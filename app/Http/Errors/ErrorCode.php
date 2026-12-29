<?php

declare(strict_types=1);

namespace App\Http\Errors;

/** Catálogo de errores del contrato (docs/API-CONTRACT.md). */
enum ErrorCode: string
{
    case BadRequest = 'BAD_REQUEST';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case OrganizationAccessDenied = 'ORGANIZATION_ACCESS_DENIED';
    case SensitivePermissionRequired = 'SENSITIVE_PERMISSION_REQUIRED';
    case SelfRoleChange = 'SELF_ROLE_CHANGE';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case LastPlatformAdmin = 'LAST_PLATFORM_ADMIN';
    case LastOrganizationAdmin = 'LAST_ORGANIZATION_ADMIN';
    case MembershipExists = 'MEMBERSHIP_EXISTS';
    case UserAlreadyActivated = 'USER_ALREADY_ACTIVATED';
    case UserInactive = 'USER_INACTIVE';
    case UserNotActivated = 'USER_NOT_ACTIVATED';
    case PayloadTooLarge = 'PAYLOAD_TOO_LARGE';
    case CsrfTokenMismatch = 'CSRF_TOKEN_MISMATCH';
    case ValidationFailed = 'VALIDATION_FAILED';
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case ActivationTokenInvalid = 'ACTIVATION_TOKEN_INVALID';
    case RateLimited = 'RATE_LIMITED';
    case InternalError = 'INTERNAL_ERROR';
    case ServiceUnavailable = 'SERVICE_UNAVAILABLE';

    public function status(): int
    {
        return match ($this) {
            self::BadRequest => 400,
            self::Unauthenticated => 401,
            self::Forbidden, self::OrganizationAccessDenied, self::SensitivePermissionRequired, self::SelfRoleChange => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::LastPlatformAdmin, self::LastOrganizationAdmin, self::MembershipExists,
            self::UserAlreadyActivated, self::UserInactive, self::UserNotActivated => 409,
            self::PayloadTooLarge => 413,
            self::CsrfTokenMismatch => 419,
            self::ValidationFailed, self::InvalidCredentials, self::ActivationTokenInvalid => 422,
            self::RateLimited => 429,
            self::InternalError => 500,
            self::ServiceUnavailable => 503,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::BadRequest => 'La solicitud no es válida.',
            self::Unauthenticated => 'Inicia sesión para continuar.',
            self::Forbidden => 'No tienes permiso para realizar esta acción.',
            self::OrganizationAccessDenied => 'No tienes acceso a esta organización.',
            self::SensitivePermissionRequired => 'Necesitas un permiso adicional en este proyecto.',
            self::SelfRoleChange => 'No puedes cambiar tu propio rol.',
            self::NotFound => 'El recurso no existe o no está disponible.',
            self::MethodNotAllowed => 'El método no está permitido en esta ruta.',
            self::LastPlatformAdmin => 'Debe quedar al menos un administrador de plataforma activo.',
            self::LastOrganizationAdmin => 'La organización debe conservar al menos un administrador activo.',
            self::MembershipExists => 'La persona ya pertenece a la organización.',
            self::UserAlreadyActivated => 'La cuenta ya fue activada.',
            self::UserInactive => 'La cuenta está desactivada.',
            self::UserNotActivated => 'La persona todavía no ha activado su cuenta.',
            self::PayloadTooLarge => 'La solicitud supera el tamaño permitido.',
            self::CsrfTokenMismatch => 'La sesión del formulario venció. Inténtalo de nuevo.',
            self::ValidationFailed => 'Revisa los datos enviados.',
            self::InvalidCredentials => 'El correo o la contraseña no son correctos.',
            self::ActivationTokenInvalid => 'El enlace no es válido o venció.',
            self::RateLimited => 'Demasiados intentos. Espera antes de volver a intentarlo.',
            self::InternalError => 'Ocurrió un error inesperado.',
            self::ServiceUnavailable => 'El servicio no está disponible por el momento.',
        };
    }

    /** Código general de un estado HTTP. */
    public static function fromStatus(int $status): self
    {
        return match ($status) {
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            413 => self::PayloadTooLarge,
            419 => self::CsrfTokenMismatch,
            422 => self::ValidationFailed,
            429 => self::RateLimited,
            503 => self::ServiceUnavailable,
            default => $status >= 400 && $status < 500 ? self::BadRequest : self::InternalError,
        };
    }
}
