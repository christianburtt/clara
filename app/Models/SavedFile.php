<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['original_name', 'stored_name', 'path', 'size', 'extension', 'mime_type'])]

class SavedFile extends Model {}
