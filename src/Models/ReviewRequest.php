<?php

namespace GradesCom\Bagisto\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One review request per order. Holds no email address, phone number or review text.
 *
 * @property int         $id
 * @property int         $order_id
 * @property string      $customer_key
 * @property string      $status
 * @property string|null $request_id
 * @property string|null $message
 * @property int         $attempts
 */
class ReviewRequest extends Model
{
    protected $table = 'grades_review_requests';

    protected $fillable = ['order_id', 'customer_key', 'status', 'request_id', 'message', 'attempts'];

    protected $casts = ['order_id' => 'integer', 'attempts' => 'integer'];
}
