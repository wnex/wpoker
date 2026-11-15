<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Поля для настроек комнаты, реакций на задачи и истории раундов голосования.
 *
 * Все колонки nullable: существующие строки не перезаписываются, комнаты и задачи
 * без новых данных просто не имеют статистики.
 */
class AddRoomInsightsColumns extends Migration
{
	/**
	 * @return void
	 */
	public function up()
	{
		Schema::table('rooms', function(Blueprint $table) {
			$table->json('settings')->nullable()->after('cardset');
		});

		Schema::table('tasks', function(Blueprint $table) {
			$table->json('reactions')->nullable()->after('story_point_view');
			$table->json('rounds')->nullable()->after('reactions');
		});
	}

	/**
	 * @return void
	 */
	public function down()
	{
		Schema::table('rooms', function(Blueprint $table) {
			$table->dropColumn('settings');
		});

		Schema::table('tasks', function(Blueprint $table) {
			$table->dropColumn(['reactions', 'rounds']);
		});
	}
}
