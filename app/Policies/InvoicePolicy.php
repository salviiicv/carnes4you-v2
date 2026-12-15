<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderPaymentStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Support\StoreAccess;

class InvoicePolicy
{
    // Solo los administradores y empleados pueden acceder al listado general.
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->hasVerifiedEmail()
            && ($user->isAdmin() || $user->isEmployee());
    }

    // Comprueba si el usuario puede consultar una factura concreta.
    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->is_active || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isEmployee()) {
            return StoreAccess::canManage($user, $invoice->store_id);
        }

        if ($user->isCustomer()) {
            return $invoice->order()
                ->where('user_id', $user->id)
                ->exists();
        }

        return false;
    }

    // La descarga requiere los mismos permisos que la consulta.
    public function download(User $user, Invoice $invoice): bool
    {
        return $this->view($user, $invoice);
    }

    // Solo el personal autorizado puede sustituir facturas simplificadas
    public function replace(User $user, Invoice $invoice): bool
    {
        return $this->viewAny($user)
            && $this->view($user, $invoice)
            && $invoice->invoice_type === InvoiceType::Simplified
            && $invoice->status === InvoiceStatus::Issued
            && $invoice->order()->where(
                'payment_status',
                OrderPaymentStatus::Paid->value
            )->exists()
            && ! $invoice->rectifications()->exists();
    }

    // Las facturas solo se emiten mediante el servicio de facturación.
    public function create(User $user): bool
    {
        return false;
    }

    // Los documentos emitidos no se pueden editar directamente.
    public function update(User $user, Invoice $invoice): bool
    {
        return false;
    }

    // Las facturas no se pueden eliminar.
    public function delete(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function restore(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function forceDelete(User $user, Invoice $invoice): bool
    {
        return false;
    }
}