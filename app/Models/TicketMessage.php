<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['workspace_id', 'author_id', 'visibility', 'body', 'request_key'])]
class TicketMessage extends Model {}
