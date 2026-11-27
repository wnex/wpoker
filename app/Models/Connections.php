<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Orchid\Filters\Filterable;
use Orchid\Screen\AsSource;

/**
 * App\Models\Connections
 *
 * @property string $id
 * @property string $uid
 * @property string $room_id
 * @property string $name
 * @property string $vote
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereText($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\News whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Connections extends Model {

	use Filterable;
	use AsSource;


	/** @var array */
	protected $fillable = ['id', 'uid', 'room_id', 'name', 'active', 'vote', 'data'];

	/** @var array */
	protected $casts = [
		'vote' => 'array',
		'data' => 'array',
	];

	protected $keyType = 'string';

	public $incrementing = false;

	/** Normalize the display name to the connections.name (VARCHAR(150)) limit. */
	public static function normalizeName($name): string {
		if (!is_string($name)) return '';

		$edgeSpace = '/^[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+$/u';
		$name = preg_replace($edgeSpace, '', $name) ?? '';
		$name = preg_replace($edgeSpace, '', mb_substr($name, 0, 150)) ?? '';
		if (in_array(mb_strtolower($name), ['no name', '[no name]', '[без имени]'], true)) return '';

		return $name;
	}

	/**
	 * @return void
	 */
	protected static function boot() {
		parent::boot();

		static::creating(function(Model $query)
		{
			$query->vote = [
				'is_voted' => false,
				'has_vote' => true,
				'value' => null,
				'view' => null,
			];

			$query->data = [];
		});
	}

}
